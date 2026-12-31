<?php

namespace Tests\Feature;

use App\Models\Ask;
use App\Models\Stock;
use App\Notifications\Letter;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    public function test_no_approval_means_the_device_is_handed_over_at_once(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $this->rule($a, 'device', []);
        $d = $this->device($a);
        $this->actingAs($s)->post("request/device/$d->id", ['due_on' => today()->addDays(7)->toDateString()])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(['used', $s->id], [$d->status, $d->user_id]);
        $this->assertTrue($d->due_on->isSameDay(today()->addDays(7)));
    }

    public function test_several_steps_in_order_and_an_old_page_cannot_approve_twice(): void
    {
        $a = $this->company();
        $hod = $this->person($a, 'hod');
        $other = $this->person($a, 'hod', ['department' => 'IT']);
        $s = $this->person($a);
        $this->rule($a, 'device', ['hod', 'admin']);
        $d = $this->device($a);
        $this->actingAs($s)->post("request/device/$d->id", ['keep' => 1]);
        $q = Ask::firstOrFail();
        $this->assertSame('pending', $d->refresh()->status);
        Notification::assertSentTo($hod, Letter::class);

        foreach ([$a, $other, $s] as $u) {
            $this->actingAs($u)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasErrors();
        }
        $this->actingAs($hod)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasNoErrors();
        $this->assertSame([1, 'wait'], [$q->refresh()->step, $q->status]);
        $this->actingAs($hod)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasErrors();
        $this->actingAs($a)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasErrors();
        $this->actingAs($a)->post("approvals/$q->id/yes", ['step' => 1])->assertSessionHasNoErrors();
        $this->assertSame('yes', $q->refresh()->status);
        $this->assertSame([$s->id, null], [$d->refresh()->user_id, $d->due_on]);
    }

    public function test_reject_and_cancel_put_the_device_back(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $this->rule($a, 'device', ['admin']);
        $d = $this->device($a);
        $this->actingAs($s)->post("request/device/$d->id", ['keep' => 1]);
        $this->actingAs($a)->post('approvals/'.Ask::max('id').'/no', ['step' => 0, 'why' => 'Tiada bajet']);
        $this->assertSame('free', $d->refresh()->status);
        $this->assertSame('Tiada bajet', Ask::first()->why);
        $this->actingAs($s)->post("request/device/$d->id", ['keep' => 1]);
        $this->actingAs($this->person($a))->post('approvals/'.Ask::max('id').'/cancel')->assertNotFound();
        $this->actingAs($s)->post('approvals/'.Ask::max('id').'/cancel')->assertSessionHasNoErrors();
        $this->assertSame('free', $d->refresh()->status);
    }

    public function test_two_people_cannot_get_the_same_device(): void
    {
        $a = $this->company();
        $this->rule($a, 'device', ['admin']);
        $d = $this->device($a);
        $this->actingAs($this->person($a))->post("request/device/$d->id", ['keep' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->person($a))->post("request/device/$d->id", ['keep' => 1])->assertSessionHasErrors();
        $this->assertSame(1, Ask::count());
    }

    public function test_amount_decides_if_stationery_needs_approval_and_stock_is_reserved(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $this->rule($a, 'stationery', ['hod', 'admin'], 5000);
        $i = $this->item($a, 20, 1000);
        $st = fn () => Stock::where('item_id', $i->id)->first();
        $this->actingAs($s)->post('stationery/take', ['at' => $a->location_id, 'items' => [$i->id => 4]])->assertSessionHasNoErrors();
        $this->assertSame([16, 0], [$st()->qty, $st()->held]);
        $this->actingAs($s)->post('stationery/take', ['at' => $a->location_id, 'items' => [$i->id => 10]])->assertSessionHasNoErrors();
        $this->assertSame([16, 10], [$st()->qty, $st()->held]);
        // Baki yang ditahan tak boleh diambil orang lain, dan kiraan tak boleh lebih rendah daripadanya.
        $this->actingAs($s)->post('stationery/take', ['at' => $a->location_id, 'items' => [$i->id => 7]])->assertSessionHasErrors('items');
        $this->actingAs($a)->post("stationery/$i->id/count", ['at' => $a->location_id, 'qty' => 9])->assertSessionHasErrors('qty');
        // Tiada ketua jabatan, jadi admin ambil alih peringkat pertama.
        $q = Ask::where('status', 'wait')->first();
        $this->actingAs($a)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("approvals/$q->id/yes", ['step' => 1])->assertSessionHasNoErrors();
        $this->assertSame([6, 0], [$st()->qty, $st()->held]);
    }

    public function test_moving_stock_between_branches_follows_its_own_rule(): void
    {
        $a = $this->company();
        $n = $this->branch($a);
        $mgr = $this->person($a, 'branch', ['location_id' => $n->id]);
        $i = $this->item($a, 20);
        $this->rule($a, 'move', ['branch', 'admin']);
        $src = $this->person($a, 'branch');
        $this->actingAs($mgr)->post("stationery/$i->id/move", ['at' => $a->location_id, 'to' => $n->id, 'qty' => 5])->assertSessionHasNoErrors();
        $q = Ask::firstOrFail();
        $this->assertSame('move', $q->kind);
        $this->actingAs($mgr)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasErrors();
        $this->actingAs($src)->post("approvals/$q->id/yes", ['step' => 0])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("approvals/$q->id/yes", ['step' => 1])->assertSessionHasNoErrors();
        $this->assertSame([15, 5], [Stock::where('location_id', $a->location_id)->value('qty'), Stock::where('location_id', $n->id)->value('qty')]);
        $this->rule($a, 'move', []);
        $this->actingAs($a)->post("stationery/$i->id/move", ['at' => $a->location_id, 'to' => $n->id, 'qty' => 5]);
        $this->assertSame(10, Stock::where('location_id', $n->id)->value('qty'));
    }

    public function test_licence_seats_run_out_and_the_key_stays_private(): void
    {
        $a = $this->company();
        $this->rule($a, 'licence', []);
        $l = $this->licence($a, 1);
        $this->actingAs($this->person($a))->post("request/licence/$l->id")->assertSessionHasNoErrors();
        $s = $this->person($a);
        $this->actingAs($s)->post("request/licence/$l->id")->assertSessionHasErrors();
        $this->actingAs($s)->post("licences/$l->id/key")->assertForbidden();
        $this->assertStringNotContainsString('ABCD', (string) \DB::table('licences')->value('key'));
        $this->actingAs($a)->get("licences/$l->id")->assertDontSee('ABCD-EFGH');
        $this->actingAs($a)->postJson("licences/$l->id/key")->assertOk()->assertSee('ABCD-EFGH-1234');
        $this->assertSame(1, $l->events()->where('kind', 'view')->count());
    }

    public function test_changing_a_rule_does_not_change_requests_already_sent(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $this->rule($a, 'device', ['admin']);
        $d = $this->device($a);
        $this->actingAs($s)->post("request/device/$d->id", ['keep' => 1]);
        $this->actingAs($a)->post('settings/rules/device', ['on' => 1, 'min' => '', 'steps' => ['hod', 'finance', 'admin']])->assertSessionHasNoErrors();
        $this->assertCount(1, Ask::first()->steps);
        $this->actingAs($a)->post('settings/rules/device', ['on' => 1, 'steps' => ['hod', 'hod']])->assertSessionHasErrors();
    }

    public function test_approving_many_at_once_skips_what_is_not_yours(): void
    {
        $a = $this->company();
        $hod = $this->person($a, 'hod');
        $s = $this->person($a);
        $this->rule($a, 'device', ['hod']);
        foreach ([1, 2] as $x) {
            $this->actingAs($s)->post('request/device/'.$this->device($a)->id, ['keep' => 1]);
        }
        $this->rule($a, 'device', ['admin']);
        $this->actingAs($s)->post('request/device/'.$this->device($a)->id, ['keep' => 1]);
        $this->actingAs($hod)->post('approvals/all', ['ids' => Ask::pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [Ask::where('status', 'yes')->count(), Ask::where('status', 'wait')->count()]);
    }
}
