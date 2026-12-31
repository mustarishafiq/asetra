<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Bill;
use App\Models\Licence;
use App\Models\Repair;
use App\Models\Stock;
use App\Models\User;

class Menu
{
    /** Angka untuk menu dan halaman utama. Dikira sekali setiap permintaan. */
    public static function counts(User $u): array
    {
        return once(fn () => ['approvals' => Desk::mine($u)->count()]
            + ($u->can('stock') ? ['stationery' => Stock::low()->when(! $u->isAdmin(), fn ($q) => $q->where('location_id', $u->location_id))->count()] : [])
            + ($u->isAdmin() ? ['licences' => Licence::soon()->count(), 'loans' => Asset::late()->count(), 'repairs' => Repair::where('status', 'new')->count()] : []));
    }

    /** @return list<array{key:string,label:string,icon:string,url:string,n:int,art:string,tint:string}> */
    public static function of(User $u, bool $owner = false): array
    {
        if ($owner) {
            return array_map(fn ($x) => ['key' => $x[0], 'label' => __($x[1]), 'icon' => $x[2], 'url' => route("owner.$x[0]"), 'n' => $x[3] ?? 0, 'art' => '', 'tint' => ''], [
                ['home', 'Home', 'home'], ['customers', 'Customers', 'building'], ['plans', 'Plans', 'cube'], ['invoices', 'Invoices', 'bill', once(fn () => Bill::whereNull('paid_at')->whereDate('due_on', '<', today())->count())],
            ]);
        }
        $n = self::counts($u);
        $all = [
            ['home', 'Home', 'home'], ['assets', 'Assets', 'cube', 'admin'], ['licences', 'Licences', 'key', 'admin'], ['request', 'Request', 'plus', 'others', 'i-laptop', 'blue'], ['stationery', 'Stationery', 'pencil', null, 'i-buku', 'amber'], ['approvals', $u->role === 'staff' ? 'My requests' : 'Approvals', 'clip', null, 'a-ok', 'green'],
            ['loans', 'Loans', 'swap', 'admin', 'a-pinjam', 'green'], ['people', 'Borrowers', 'user', 'admin', 'f-l1', 'rose'], ['repairs', 'Repairs', 'wrench', 'admin', 'a-alat', 'orange'], ['suppliers', 'Suppliers', 'truck', 'admin', 'a-lori', 'amber'], ['audit', 'Audit', 'scan', 'admin', 'i-qr', 'blue'], ['reports', 'Reports', 'chart', 'reports', 'a-lapor', 'green'], ['settings', 'Settings', 'sliders', 'admin', 'a-tetap', 'violet'],
        ];

        return array_values(array_map(
            fn ($x) => ['key' => $x[0], 'label' => __($x[1]), 'icon' => $x[2], 'url' => route($x[0]), 'n' => $n[$x[0]] ?? 0, 'art' => $x[4] ?? '', 'tint' => $x[5] ?? 'blue'],
            array_filter($all, fn ($x) => match ($x[3] ?? null) {
                'admin' => $u->isAdmin(), 'others' => ! $u->isAdmin(), 'reports' => $u->reads(), default => true
            })
        ));
    }
}
