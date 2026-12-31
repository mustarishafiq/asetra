<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Item;
use App\Models\Licence;
use App\Models\Repair;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Support\Spend;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private function csv(string $url): string
    {
        $r = $this->get($url)->assertOk();

        return $r->streamedContent();
    }

    public function test_supplier_is_picked_or_added_from_any_form(): void
    {
        $a = $this->company();
        $this->actingAs($a)->post('suppliers', ['name' => 'Kedai Maju', 'kinds' => ['devices'], 'phone' => '03-1234 5678'])->assertSessionHasNoErrors();
        $s = Supplier::firstOrFail();
        $new = ['name' => 'Laptop', 'kind' => 'laptop', 'price' => '100', 'location_id' => $a->location_id];
        $this->post('assets', $new + ['supplier_id' => $s->id])->assertSessionHasNoErrors();
        // Nama sama dengan huruf lain tidak buat pendua.
        $this->post('assets', $new + ['supplier_name' => ' kedai  MAJU '])->assertSessionHasNoErrors();
        $this->post('assets', $new + ['supplier_name' => 'Kedai Baru'])->assertSessionHasNoErrors();
        $this->assertSame(2, Supplier::count());
        $this->assertSame(2, $s->assets()->count());
        $this->post('licences', ['name' => 'Figma', 'seats' => 2, 'cost' => '500', 'supplier_id' => $s->id])->assertSessionHasNoErrors();
        $this->assertSame(['devices', 'licences'], $s->refresh()->kinds);
        $i = $this->item($a);
        $this->post("stationery/$i->id/receive", ['at' => $a->location_id, 'qty' => 3, 'supplier_id' => $s->id])->assertSessionHasNoErrors();
        $this->assertSame($s->id, StockMove::where('kind', 'receive')->value('supplier_id'));
        $this->get("suppliers/$s->id")->assertOk()->assertSee('Kedai Maju')->assertSee('Figma');

        $this->post("suppliers/$s->id/delete")->assertSessionHasErrors('name');
        $this->post("suppliers/$s->id", ['name' => 'Kedai Maju', 'kinds' => ['devices'], 'hide' => 1])->assertSessionHasNoErrors();
        $this->get('suppliers/pick?q=maju')->assertDontSee('data-id="'.$s->id.'"', false);
        $this->post('suppliers', ['name' => 'Kosong', 'kinds' => ['repairs']]);
        $this->post('suppliers/'.Supplier::where('name', 'Kosong')->value('id').'/delete')->assertSessionHasNoErrors();
        $this->assertSame(0, Supplier::where('name', 'Kosong')->count());
    }

    public function test_suppliers_and_reports_stay_inside_one_company(): void
    {
        $b = $this->company('Dua');
        $this->in($b);
        $s = Supplier::create(['name' => 'Pembekal Dua', 'kinds' => ['devices']]);
        $this->device($b, ['name' => 'Rahsia Dua', 'supplier_id' => $s->id]);
        $a = $this->company('Satu');
        $this->actingAs($a);
        foreach (["suppliers/$s->id", "suppliers/$s->id/edit"] as $p) {
            $this->get($p)->assertNotFound();
        }
        $this->post("suppliers/$s->id", ['name' => 'X', 'kinds' => ['devices']])->assertNotFound();
        $this->post('assets', ['name' => 'Laptop', 'kind' => 'laptop', 'price' => '100', 'location_id' => $a->location_id, 'supplier_id' => $s->id])->assertSessionHasErrors('supplier_id');
        $this->get('suppliers/pick?q=pembekal')->assertDontSee('data-id="'.$s->id.'"', false);
        foreach (['reports/export', 'reports/export?tab=devices', 'suppliers/export', 'assets/export'] as $p) {
            $this->assertStringNotContainsString('Dua', $this->csv($p));
        }
        $this->assertStringNotContainsString('3900.00', $this->csv('reports/export'));
    }

    public function test_only_people_who_handle_money_see_reports(): void
    {
        $a = $this->company();
        foreach (['finance' => 200, 'gm' => 200, 'hod' => 403, 'branch' => 403, 'staff' => 403] as $role => $code) {
            $this->actingAs($this->person($a, $role))->get('reports')->assertStatus($code);
            $this->get('reports/export')->assertStatus($code);
            $this->get('suppliers')->assertForbidden();
            $this->get('licences/export/file')->assertForbidden();
        }
    }

    public function test_spending_adds_up_and_opening_stock_is_not_spending(): void
    {
        $a = $this->company();
        $north = $this->branch($a);
        $this->actingAs($a);
        $d = $this->device($a, ['price' => 390000]);
        $this->device($a, ['price' => 100000, 'bought_on' => today()->subYears(3)]);
        $this->device($a, ['price' => 50000, 'location_id' => $north->id]);
        $this->post('licences', ['name' => 'Figma', 'seats' => 4, 'cost' => '1000']);
        $l = Licence::firstOrFail();
        $this->post("licences/$l->id/renew", ['ends_on' => today()->addYear()->toDateString(), 'cost' => '1200'])->assertSessionHasNoErrors();
        $this->post("assets/$d->id/fault", ['problem' => 'Retak']);
        $r = Repair::firstOrFail();
        $this->post("repairs/$r->id", ['do' => 'start']);
        $this->post("repairs/$r->id", ['do' => 'done', 'cost' => '80.50', 'supplier_name' => 'Kedai Servis'])->assertSessionHasNoErrors();
        $this->post('stationery', ['name' => 'Pen', 'shelf' => 'writing', 'unit' => 'pens', 'price' => '2', 'min' => 1, 'max' => 9, 'qty' => 100, 'at' => $a->location_id])->assertSessionHasNoErrors();
        $i = Item::firstOrFail();
        $this->post("stationery/$i->id/receive", ['at' => $a->location_id, 'qty' => 10])->assertSessionHasNoErrors();
        $this->in($a);

        $by = Spend::rows(today()->subMonth(), today())->groupBy('kind')->map->sum('v');
        $this->assertSame(['devices' => 440000, 'licences' => 220000, 'repairs' => 8050, 'stationery' => 2000], $by->sortKeys()->all());
        $this->assertStringContainsString('Total,4400.00,2200.00,80.50,20.00,6700.50', $this->csv('reports/export?per=month'));
        // Lokasi menapis semua kecuali lesen, yang ditinggalkan.
        $this->assertStringContainsString('Total,500.00,0.00,0.00,500.00', $this->csv("reports/export?per=month&place=$north->id"));
        $this->assertStringContainsString('80.50,3900.00,2%', $this->csv('reports/export?tab=repairs'));
        $this->assertStringContainsString('Figma,,0,4,1200.00,300.00,1200.00', $this->csv('reports/export?tab=licences'));
        // Tarikh pelik tidak merosakkan halaman.
        foreach (['per=own&from=xx&to=2026-99-99', 'per=own&from=2030-01-01&to=2020-01-01', 'per[]=1&place=abc&tab[]=x', 'per=own&from=1991-01-01'] as $q) {
            $this->get("reports?$q")->assertOk();
        }
    }

    public function test_exports_never_hold_licence_keys_and_keep_branches_apart(): void
    {
        $a = $this->company();
        $north = $this->branch($a);
        $l = $this->licence($a);
        $s = $this->person($a);
        $l->users()->attach($s->id);
        $this->item($a);
        $this->actingAs($a);
        $x = $this->csv('licences/export/file');
        $this->assertStringContainsString('Figma', $x);
        $this->assertStringContainsString('Yes', $x);
        $this->assertStringNotContainsString('ABCD', $x);
        $this->assertStringNotContainsString('1234', $x);
        $this->assertStringContainsString($s->name, $this->csv('licences/export/file?what=seats'));
        $hq = $a->location->name;
        $this->assertStringContainsString($hq, $this->csv('stationery/export/file?what=stock'));
        $this->assertStringContainsString($hq, $this->csv('stationery/export/file?what=stock&at='.$a->location_id));

        $m = $this->person($a, 'branch', ['location_id' => $north->id]);
        $this->actingAs($m);
        foreach (['', '&at='.$a->location_id] as $q) {
            $this->assertStringNotContainsString($hq, $this->csv("stationery/export/file?what=stock$q"));
        }
        $this->actingAs($this->person($a))->get('stationery/export/file?what=stock')->assertForbidden();
    }

    public function test_negative_numbers_stay_numbers_and_formulas_do_not_run(): void
    {
        $a = $this->company();
        $i = $this->item($a);
        $this->device($a, ['name' => '=1+1']);
        $this->actingAs($a)->post("stationery/$i->id/count", ['at' => $a->location_id, 'qty' => 5])->assertSessionHasNoErrors();
        $this->assertStringContainsString(',-15,', $this->csv('stationery/export/file?what=moves'));
        $this->assertStringContainsString("'=1+1", $this->csv('assets/export'));
    }

    public function test_old_repair_shop_names_become_suppliers(): void
    {
        $a = $this->company();
        $d = $this->device($a);
        Artisan::call('migrate:rollback', ['--step' => 1]);
        $this->assertTrue(Schema::hasColumn('repairs', 'vendor'));
        foreach (['Kedai Ali', 'kedai ali ', 'Kedai Abu', null] as $v) {
            DB::table('repairs')->insert(['team_id' => $a->team_id, 'asset_id' => $d->id, 'problem' => 'x', 'status' => 'done', 'vendor' => $v]);
        }
        Artisan::call('migrate');
        $this->in($a);
        $this->assertSame(['Kedai Abu', 'Kedai Ali'], Supplier::orderBy('name')->pluck('name')->all());
        $this->assertSame(2, Supplier::where('name', 'Kedai Ali')->first()->repairs()->count());
        $this->assertSame(1, Asset::count());
    }
}
