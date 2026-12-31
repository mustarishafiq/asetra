<?php

namespace Tests\Feature;

use App\Models\Ask;
use App\Models\Bill;
use App\Models\Pay;
use App\Models\PayLink;
use App\Models\Repair;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Tests\TestCase;

class PagesTest extends TestCase
{
    /** Setiap skrin dibuka dalam BM dengan data contoh. Tiada ralat dan tiada ayat yang belum diterjemah. */
    public function test_every_page_opens_and_is_in_malay(): void
    {
        $this->seed(DatabaseSeeder::class);
        User::query()->update(['locale' => 'ms']);
        $a = User::where('email', 'admin@example.com')->first();
        app(Tenant::class)->id = $a->team_id;
        $ask = Ask::where('status', 'wait')->value('id');
        $rep = Repair::pluck('id', 'status');
        $bill = Bill::where('team_id', $a->team_id)->value('id');
        $open = Bill::create(['team_id' => $a->team_id, 'number' => 'AS-99999', 'plan' => 'Growth', 'cycle' => 'month', 'amount' => 24900, 'from_on' => today()->addYear(), 'to_on' => today()->addYear()->addMonth(), 'due_on' => today()]);
        $bad = Pay::create(['pay_link_id' => PayLink::active()->value('id'), 'bill_id' => $open->id, 'code' => 'AS99999X', 'amount' => 100, 'status' => 'paid', 'problem' => 'amount', 'paid_at' => now()]);
        $go = fn (User $u, array $x) => collect($x)->each(fn ($p) => $this->assertSame(200, $this->actingAs($u)->get($p)->getStatusCode(), $p));
        $go($a, ['/', 'account', 'account/two-step', 'more', 'scan', 'assets', 'assets?view=table', 'assets?q=zzz', 'assets/labels?ids=1,2', 'assets/1', 'assets/2/edit', 'assets/2/fault', 'assets/export', 'add', 'add?what=licence', 'add?what=stationery',
            'licences', 'licences?when=soon', 'licences/1', 'licences/1/edit', 'licences/1/renew', 'loans', 'loans?when=late', 'people', 'people?has=late', 'people/2', 'people/pick', 'suppliers', 'suppliers?q=zzz', 'suppliers?show=off', 'suppliers/1', 'suppliers/5', 'suppliers/1/edit', 'suppliers/new', 'suppliers/pick?q=baru', 'suppliers/pick?kind=repairs', 'suppliers/export', 'assets?supplier=1', 'reports', 'reports?per=month', 'reports?per=90&place=1', 'reports?per=own&from=2024-01-01&to=2026-12-31', 'reports?tab=devices', 'reports?tab=licences', 'reports?tab=stationery', 'reports?tab=stationery&place=1', 'reports?tab=repairs', 'reports?tab=repairs&per=month', 'licences/export', 'stationery/export', 'loans/export', 'repairs/export', 'repairs', "repairs/$rep[new]", "repairs/$rep[doing]", "repairs/$rep[done]",
            'stationery', 'stationery?low=1', 'stationery/1', 'stationery/1/edit', 'stationery/1?do=move', 'stationery/branches', 'stationery/buy', 'stationery/take?at=1&items=1:2', 'approvals', 'approvals?turn=closed', "approvals/$ask", "approvals/$ask?reject=1", 'audit',
            'settings', 'settings/staff', 'settings/staff/2', 'settings/staff/new', 'settings/locations', 'settings/locations/1', 'settings/locations/new', 'settings/brand', 'billing', 'billing/plan', "billing/$bill", 'import/assets', 'import/staff', 'import/assets/sample',
            'owner', 'owner/customers', 'owner/customers/new', 'owner/customers/2', 'owner/plans', 'owner/plans/1', 'owner/invoices', 'owner/customers?state=late', 'owner/invoices?month=2026-12', "owner/invoices/$bill", 'owner/payments', 'owner/payments?new=1', "owner/payments/$bad->id", "billing/$open->id", "billing/$open->id?pay=$bad->code"]);
        $go(User::where('role', 'hod')->first(), ['/', 'approvals', 'stationery', 'request', 'account']);
        $go(User::where('role', 'staff')->whereNotNull('password')->first(), ['/', 'approvals', 'stationery', 'request', 'request?what=licence', 'more', 'scan']);
        $go(User::where('role', 'finance')->first(), ['/', 'reports', 'reports?tab=devices', 'more']);
        $this->actingAs($a)->get('assets/9999')->assertNotFound();
        $this->artisan('asetra:daily')->assertSuccessful();

        auth()->logout();
        $this->withSession(['locale' => 'ms']);
        foreach (['login', 'signup', 'password', 'tiada-halaman'] as $p) {
            $this->get($p);
        }
        $this->assertSame([], array_keys($this->missing));
    }

    public function test_new_company_starts_empty_without_errors(): void
    {
        $a = $this->company();
        foreach (['/', 'assets', 'licences', 'stationery', 'approvals', 'loans', 'people', 'repairs', 'suppliers', 'reports', 'reports?tab=devices', 'reports?tab=licences', 'reports?tab=stationery', 'reports?tab=repairs', 'audit', 'settings', 'settings/staff', 'settings/locations', 'billing'] as $p) {
            $this->actingAs($a)->get($p)->assertOk();
        }
    }

    public function test_english_is_the_default_and_the_choice_is_kept(): void
    {
        $this->get('login')->assertSee('Log in');
        $a = $this->company();
        $this->actingAs($a)->get('assets')->assertSee('Add device');
        $this->post('language/ms');
        $this->actingAs($a->fresh())->get('assets')->assertSee('Daftar peranti');
    }

    public function test_audit_loan_and_repair_round_trip(): void
    {
        $a = $this->company();
        $s = $this->person($a);
        $this->rule($a, 'device', []);
        $d = $this->device($a);
        $this->device($a);
        $this->actingAs($a)->post("request/device/$d->id", ['user_id' => $s->id, 'due_on' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->travel(3)->days();
        $this->get('loans?when=late')->assertSee($d->name);
        $this->post("assets/$d->id/back", ['location_id' => $a->location_id, 'problem' => 'Skrin retak'])->assertSessionHasNoErrors();
        $this->assertNull($d->refresh()->user_id);
        $r = Repair::firstOrFail();
        $this->post("repairs/$r->id", ['do' => 'start', 'supplier_name' => 'Kedai'])->assertSessionHasNoErrors();
        $this->assertSame('repair', $d->refresh()->status);
        $this->post("repairs/$r->id", ['do' => 'done', 'cost' => '120.50'])->assertSessionHasNoErrors();
        $this->assertSame(['free', 12050], [$d->refresh()->status, $r->refresh()->cost]);
        $this->post('audit');
        $this->post('audit/find', ['code' => route('scan', $d->code)])->assertSessionHasNoErrors();
        $this->post('audit/find', ['code' => 'tiada'])->assertStatus(422);
        $this->post('audit/close')->assertSessionHasNoErrors();
        $this->get('audit')->assertSee('1 of 2 found');
    }
}
