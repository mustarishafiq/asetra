<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Bill;
use App\Models\Plan;
use App\Models\Team;
use App\Models\User;
use App\Support\Billing;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    public function test_one_company_never_sees_another(): void
    {
        $b = $this->company('Dua');
        $d = $this->device($b);
        $l = $this->licence($b);
        $i = $this->item($b);
        $p = $this->person($b);
        $a = $this->company('Satu');
        $this->actingAs($a);
        foreach (["assets/$d->id", "assets/$d->id/edit", "licences/$l->id", "stationery/$i->id", "people/$p->id", "settings/staff/$p->id", "settings/locations/$b->location_id"] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->get("q/$d->code")->assertSessionHasErrors();
        $this->post("request/device/$d->id", ['keep' => 1])->assertNotFound();
        $this->post("licences/$l->id/key")->assertNotFound();
        $this->post('stationery/take', ['at' => $b->location_id, 'items' => [$i->id => 1]])->assertNotFound();
        $this->in($a);
        $mine = $this->device($a);
        $this->post("request/device/$mine->id", ['keep' => 1, 'user_id' => $p->id])->assertSessionHasErrors('user_id');
        $this->post("assets/$mine->id", ['name' => 'X', 'kind' => 'laptop', 'location_id' => $b->location_id, 'price' => 1, 'tag' => 'X-1'])->assertSessionHasErrors('location_id');
        $this->get('assets')->assertDontSee($d->tag.'</small>'.$d->id, false)->assertOk();
        $this->assertSame(1, Asset::count());
    }

    public function test_staff_cannot_open_admin_or_owner_pages(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $d = $this->device($a);
        foreach (['assets', "assets/$d->id", 'licences', 'loans', 'people', 'repairs', 'audit', 'settings', 'settings/staff', 'billing', 'add', 'import/assets', 'stationery/buy', 'owner'] as $u) {
            $this->actingAs($s)->get($u)->assertForbidden();
        }
        $this->actingAs($a)->get('owner')->assertForbidden();
        $this->actingAs($s)->get('people/'.$a->id)->assertForbidden();
        $this->actingAs($s)->get("q/$d->code")->assertOk();
    }

    public function test_plan_limits(): void
    {
        $a = $this->company('Kecil', 'Starter');
        $a->team->plan->update(['assets' => 2, 'staff' => 2, 'locations' => 1]);
        $new = ['name' => 'PC', 'kind' => 'pc', 'location_id' => $a->location_id, 'price' => '10', 'count' => 3];
        $this->actingAs($a)->post('assets', $new)->assertSessionHasErrors();
        $this->post('assets', ['count' => 2] + $new)->assertSessionHasNoErrors();
        $this->assertSame(['PC-0001', 'PC-0002'], Asset::orderBy('id')->pluck('tag')->all());
        $this->post('settings/staff', ['name' => 'Baru', 'role' => 'staff'])->assertSessionHasNoErrors();
        $this->post('settings/staff', ['name' => 'Lagi', 'role' => 'staff'])->assertSessionHasErrors();
        $this->post('settings/locations', ['name' => 'Utara', 'kind' => 'branch'])->assertSessionHasErrors();
    }

    public function test_ended_plan_is_read_only_until_paid(): void
    {
        $a = $this->company();
        $d = $this->device($a);
        $a->team->update(['trial_ends_on' => today()->subDay()]);
        $this->actingAs($a)->get('assets')->assertOk();
        $this->get('assets/export')->assertOk();
        $this->postJson("assets/$d->id/retire")->assertStatus(423);
        $p = Plan::where('name', 'Growth')->first();
        $this->post('billing/plan', ['plan' => $p->id, 'cycle' => 'year'])->assertSessionHasNoErrors();
        $b = Bill::firstOrFail();
        $this->assertSame([$p->year, 'year'], [$b->amount, $b->cycle]);
        $this->assertNull(Billing::bill($a->team)->id === $b->id ? null : 'dua invois');

        $o = $this->company('Pemilik');
        $o->forceFill(['operator' => true])->save();
        $this->actingAs($o)->post("owner/invoices/$b->id/paid")->assertSessionHasNoErrors();
        $this->post("owner/invoices/$b->id/paid")->assertSessionHasErrors();
        $t = Team::find($a->team_id);
        $this->assertSame('active', $t->state());
        $this->assertTrue($t->paid_until->isSameDay(today()->addYearNoOverflow()->subDay()));
        $this->actingAs($a->fresh())->post("assets/$d->id/retire")->assertSessionHasNoErrors();
        $this->in($a);
        $this->assertSame('retired', $d->refresh()->status);
    }

    public function test_daily_run_bills_once_and_late_company_keeps_working_during_grace(): void
    {
        $a = $this->company();
        $a->team->update(['trial_ends_on' => today()->subMonth(), 'paid_until' => today()->addDays(5)]);
        $this->artisan('asetra:daily')->assertSuccessful();
        $this->artisan('asetra:daily')->assertSuccessful();
        $this->assertSame(1, Bill::count());
        $this->travel(10)->days();
        $this->assertSame('late', $a->team->refresh()->state());
        $this->assertFalse($a->team->locked());
        $this->travel(20)->days();
        $this->assertTrue($a->team->refresh()->locked());
    }

    public function test_suspended_company_and_closed_person_are_logged_out(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $s->update(['active' => false]);
        $this->actingAs($s)->get('/')->assertRedirect('login');
        $a->team->forceFill(['blocked_at' => now()])->save();
        $this->actingAs($a->fresh())->get('/')->assertRedirect('login');
    }

    public function test_last_admin_and_holder_of_devices_cannot_be_closed(): void
    {
        $a = $this->company();
        $this->actingAs($a)->post("settings/staff/$a->id/off")->assertSessionHasErrors();
        $this->post("settings/staff/$a->id", ['name' => $a->name, 'role' => 'staff', 'email' => $a->email, 'department' => 'IT'])->assertSessionHasErrors('role');
        $s = $this->person($a);
        $this->device($a, ['status' => 'used', 'user_id' => $s->id]);
        $this->post("settings/staff/$s->id/off")->assertSessionHasErrors();
    }

    public function test_import_is_all_or_nothing(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $csv = fn ($t) => ['file' => UploadedFile::fake()->createWithContent('a.csv', $t)];
        $this->actingAs($a)->post('import/assets', $csv("Name,Type,Price\nLaptop A,Laptop,3900\nBenda,Kapal,1"))->assertSessionHasErrors('file');
        $this->assertSame(0, Asset::count());
        $this->post('import/assets', $csv("Name,Type,Tag,Price,Staff no\nLaptop A,Laptop,,\"3,900.50\",$s->staff_no\nTelefon B,Telefon,HP-9,1900,"))->assertSessionHasNoErrors();
        $x = Asset::orderBy('id')->get();
        $this->assertSame([390050, $s->id, 'used'], [$x[0]->price, $x[0]->user_id, $x[0]->status]);
        $this->assertSame(['HP-9', 'telefon', 'free'], [$x[1]->tag, $x[1]->kind, $x[1]->status]);
        $this->get('import/staff/sample')->assertOk();
    }

    public function test_sign_up_invite_and_log_in(): void
    {
        $this->post('signup', ['team' => 'Baru Sdn Bhd', 'name' => 'Ali', 'email' => 'ali@example.com', 'password' => 'rahsia123', 'plan' => Plan::value('id'), 'cycle' => 'month'])->assertSessionHasNoErrors();
        $a = User::where('email', 'ali@example.com')->firstOrFail();
        $this->assertSame(['admin', 'trial', false], [$a->role, $a->team->state(), (bool) $a->operator]);
        $r = $this->actingAs($a)->post('settings/staff', ['name' => 'Siti', 'role' => 'staff', 'email' => 'siti@example.com']);
        $r->assertSessionHasNoErrors();
        $s = User::where('email', 'siti@example.com')->firstOrFail();
        $url = $s->newInvite();
        $this->post('logout');
        $this->get('invite/salah')->assertNotFound()->assertSee('expired');
        $this->get($url)->assertOk()->assertSee('name="password"', false);
        $this->post($url, ['email' => 'siti@example.com', 'password' => 'rahsia456'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($s->refresh());
        $this->post('logout');
        $this->post('login', ['email' => 'siti@example.com', 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->post('login', ['email' => 'siti@example.com', 'password' => 'rahsia456'])->assertRedirect();
        $this->assertAuthenticated();
    }
}
