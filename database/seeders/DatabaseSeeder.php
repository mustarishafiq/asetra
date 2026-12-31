<?php

namespace Database\Seeders;

use App\Http\Controllers\AuthController;
use App\Models\Asset;
use App\Models\Bill;
use App\Models\Item;
use App\Models\Licence;
use App\Models\Location;
use App\Models\Plan;
use App\Models\Rule;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\User;
use App\Support\Billing;
use App\Support\Desk;
use App\Support\PayDesk;
use App\Support\StockDesk;
use App\Support\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Data contoh untuk cuba sistem. Semua orang dan syarikat rekaan. Kata laluan: password */
class DatabaseSeeder extends Seeder
{
    private const NAMES = ['Farid Osman', 'Mei Ling Tan', 'Kavitha Raj', 'Hafiz Rahman', 'Siti Noraini', 'Jason Lim', 'Ahmad Faiz Abdullah', 'Nurul Izzati Zainal', 'Lee Xin Yi', 'Lim Wei Jie', 'Nur Aisyah Mokhtar', 'Wong Wei Jie', 'Priya Krishnan', 'Ganesh Subramaniam', 'Wong Hui Min', 'Goh Zhi Wei', 'Azlan Hashim', 'Nur Syafiqah Idris', 'Khairul Anuar', 'Chong Mei Yee', 'Suresh Pillai', 'Zulkifli Ahmad', 'Tan Kok Wai', 'Rosnah Ismail', 'Daniel Ong', 'Amirah Yusof', 'Rajesh Kumar', 'Low Siew Ping', 'Hakim Salleh', 'Fatimah Zahra', 'Kelvin Yap', 'Deepa Nair', 'Iskandar Shah', 'Cheah Li Wen', 'Norliza Hamid', 'Arjun Menon', 'Syed Imran', 'Teoh Boon Keat', 'Maria Fernandez', 'Yusri Kamal'];

    private const FACES = ['m2', 'l0', 'i0', 'm1', 'h1', 'c1', 'm0', 'h2', 'l1', 'c0', 'h0', 'n1', 'i0', 'i1', 'b0', 'n0', 'm3', 'h3'];

    public function run(): void
    {
        throw_if(app()->isProduction(), \RuntimeException::class, 'Data contoh tak boleh dimasukkan ke sistem sebenar. Tukar APP_ENV=local untuk mencuba.');
        config(['mail.default' => 'array']);
        mt_srand(7);
        $admin = AuthController::open(['plan' => Plan::where('name', 'Growth')->value('id'), 'cycle' => 'month', 'team' => 'Contoh Sdn Bhd', 'name' => 'Aina Hassan', 'email' => 'admin@example.com', 'password' => 'password']);
        $admin->forceFill(['face' => 'h3', 'staff_no' => 'S-1000', 'operator' => true])->save();
        $t = $admin->team;
        $t->update(['trial_ends_on' => today()->subMonths(7), 'paid_until' => today()->addDays(5), 'created_at' => now()->subMonths(8)]);
        app(Tenant::class)->id = $t->id;
        auth()->setUser($admin);

        $loc = [Location::first()];
        foreach ([['Sales Office', 'shop', 1], ['IT Store', 'store', 0], ['North Branch', 'branch', 1], ['South Branch', 'branch3', 1], ['East Branch', 'branch2', 1], ['Training Centre', 'training', 0], ['Klang Warehouse', 'warehouse', 1], ['Server Room', 'server', 0]] as $l) {
            $loc[] = Location::create(['name' => $l[0], 'kind' => $l[1], 'stocked' => (bool) $l[2]]);
        }
        $dep = config('asetra.departments');
        $people = [$admin];
        foreach (self::NAMES as $i => $n) {
            $role = $i < 8 ? 'hod' : ['8' => 'finance', '9' => 'gm', '10' => 'branch', '11' => 'branch'][$i] ?? 'staff';
            $people[] = User::create(['team_id' => $t->id, 'name' => $n, 'staff_no' => 'S-'.(1001 + $i), 'department' => $dep[$i % 8], 'role' => $role, 'face' => self::FACES[$i] ?? null, 'location_id' => $loc[$i === 10 ? 3 : ($i === 11 ? 4 : ($i % 3 ? 0 : [0, 1, 3, 4, 5, 7][$i % 6]))]->id,
                'email' => $i < 13 ? ($i < 8 ? 'hod' : $role).($i ? $i + 1 : '').'@example.com' : null, 'password' => $i < 13 ? 'password' : null]);
        }
        foreach (['device' => [0, ['hod', 'admin']], 'licence' => [0, ['hod', 'finance', 'admin']], 'stationery' => [5000, ['hod', 'admin']], 'move' => [0, ['branch', 'admin']]] as $k => $r) {
            Rule::where('kind', $k)->first()->update(['min' => $r[0], 'steps' => $r[1]]);
        }

        // ---------- pembekal ----------
        $sup = [];
        foreach ([['Contoh Komputer Sdn Bhd', ['devices', 'repairs'], 'Lim Contoh'], ['Digital Rekaan Enterprise', ['devices', 'licences'], 'Aida Contoh'], ['Awan Perisian Sdn Bhd', ['licences'], 'Ravi Contoh'], ['Kedai Servis Contoh', ['repairs'], 'Man Contoh'], ['Kertas & Pena Trading', ['stationery'], 'Suzy Contoh'], ['Stesen Pejabat Rekaan', ['stationery', 'devices'], 'Hana Contoh'], ['Rangkaian Maju Contoh', ['devices'], null], ['Tinta Jaya Contoh', ['stationery'], 'Wong Contoh']] as $j => $x) {
            $sup[] = Supplier::create(['name' => $x[0], 'kinds' => $x[1], 'person' => $x[2], 'phone' => '03-5550 10'.(10 + $j), 'email' => $x[2] ? 'jualan'.($j + 1).'@example.com' : null, 'address' => ($j * 7 + 3).', Jalan Contoh '.($j + 1).', 50000 Kuala Lumpur', 'note' => $j === 4 ? 'Hantar setiap Selasa dan Khamis. Tempoh bayaran 30 hari.' : null]);
        }

        // ---------- peranti ----------
        $cost = ['laptop' => 3900, 'pc' => 3400, 'telefon' => 1900, 'tablet' => 2100, 'router' => 850, 'pelayan' => 9800, 'skrin' => 1100, 'pencetak' => 2700, 'projektor' => 2300, 'papan' => 260];
        $mix = ['laptop', 'laptop', 'skrin', 'laptop', 'pc', 'telefon', 'laptop', 'tablet', 'skrin', 'telefon', 'laptop', 'papan', 'router', 'laptop', 'pencetak', 'pc', 'projektor', 'telefon', 'laptop', 'skrin'];
        $assets = [];
        for ($i = 0; $i < 118; $i++) {
            $k = $i % 59 === 40 ? 'pelayan' : $mix[$i % 20];
            $d = $dep[$i % 8];
            $at = Carbon::today()->subDays(60 + mt_rand(0, 1300));
            $a = Asset::create(['name' => ($k === 'pelayan' ? 'File' : $d).' '.strtolower(config("asetra.kinds.$k.0")).' '.(intdiv($i, 8) + 1), 'kind' => $k, 'tag' => Asset::nextTag($k), 'location_id' => $k === 'pelayan' ? $loc[8]->id : $loc[$i % 4 ? mt_rand(0, 8) : 0]->id, 'price' => ($cost[$k] + mt_rand(-3, 6) * 50) * 100, 'bought_on' => $at, 'life' => config("asetra.kinds.$k.3"), 'serial' => 'SN'.mt_rand(10000, 99999), 'warranty_on' => $at->copy()->addYears(3), 'supplier_id' => $i % 11 === 10 ? null : $sup[in_array($k, ['router', 'pelayan'], true) ? 6 : ($i % 3 ? 0 : ($i % 2 ? 1 : 5))]->id]);
            Carbon::setTestNow($at->copy()->addHours(9));
            $a->log('add');
            if (! in_array($k, ['router', 'pelayan', 'pencetak'], true) && $i % 6) {
                $u = $people[($i * 7) % count($people)];
                $due = $i % 5 === 1 ? today()->addDays(($i * 13) % 34 - 5) : null;
                Carbon::setTestNow();
                $since = $i % 5 === 1 ? Carbon::today()->subDays(12 + $i % 9) : $at->copy()->addDays(5);
                $due = $i % 5 === 1 ? Carbon::today()->addDays(($i * 13) % 34 - 5) : null;
                $a->update(['status' => 'used', 'user_id' => $u->id, 'lent_on' => $since, 'due_on' => $due]);
                Carbon::setTestNow($since->copy()->addHours(10));
                $a->log('give', $u);
            }
            Carbon::setTestNow();
            $assets[] = $a->refresh();
        }
        $bad = ['Battery drains fast', 'Screen flickers', 'Broken port', 'Cracked screen', 'Noisy fan', 'Weak signal', 'Paper jam'];
        foreach ([3, 14, 27, 33, 52, 61, 70, 77, 84, 90, 12, 45, 66, 99, 101, 108, 5, 19, 24, 38] as $j => $i) {
            $a = $assets[$i];
            $new = $j < 5;
            $doing = $j >= 5 && $j < 8;
            $day = now()->subDays($new ? $j + 1 : ($doing ? $j + 3 : ($j - 7) * 26));
            $r = $a->repairs()->create(['team_id' => $t->id, 'by_id' => $admin->id, 'problem' => $bad[$j % 7], 'status' => $new ? 'new' : ($doing ? 'doing' : 'done'), 'supplier_id' => $new ? null : $sup[$j % 3 ? 3 : 0]->id, 'cost' => $new || $doing ? 0 : (80 + ($j * 37) % 420) * 100, 'started_at' => $new ? null : $day->copy()->addDay(), 'done_at' => $new || $doing ? null : $day->copy()->addDays(4)]);
            $r->forceFill(['created_at' => $day])->save();
            $a->log('fault', note: $r->problem);
            $doing && $a->update(['status' => 'repair']);
        }

        // ---------- lesen ----------
        foreach ([['Adobe Creative Cloud', 'Design', 6, 5, 9, 16800], ['Microsoft 365', 'Email and documents', 45, 41, 21, 13500], ['AutoCAD LT', 'Technical drawing', 2, 1, -4, 4600], ['Figma', 'Design', 8, 6, 62, 4320], ['Antivirus Pro', 'Security', 60, 38, 118, 3600], ['Windows 11 Pro', 'Operating system', 50, 33, null, 0], ['Zoom Workplace', 'Communication', 10, 10, 154, 7200], ['SQL Account', 'Accounting', 5, 4, 13, 3200], ['Canva Pro', 'Design', 10, 7, 205, 1980], ['TeamViewer', 'Remote support', 3, 2, 243, 2400], ['Power BI', 'Reports', 6, 3, 300, 2880], ['Slack Pro', 'Communication', 20, 14, 331, 6900]] as $j => $l) {
            $x = Licence::create(['name' => $l[0], 'use' => $l[1], 'key' => strtoupper(implode('-', str_split(substr(md5($l[0]), 0, 20), 5))), 'seats' => $l[2], 'cost' => $l[5] * 100, 'ends_on' => $l[4] === null ? null : today()->addDays($l[4]), 'supplier_id' => $j === 9 ? null : $sup[$j % 4 === 1 ? 1 : 2]->id]);
            Carbon::setTestNow(($l[4] === null ? now()->subMonths(8) : now()->addDays($l[4])->subYearNoOverflow())->min(now()));
            $x->log('add');
            Carbon::setTestNow();
            $x->users()->attach(collect($people)->slice($j % 3)->take($l[3])->pluck('id'));
        }

        // ---------- alat tulis ----------
        $goods = ['A4 paper 80gsm|kertas|paper|reams|20|80|13.5', 'Blue pen|pen|writing|pens|50|200|1.2', 'Black printer toner|dakwat|ink|units|4|12|245', 'A5 notebook|buku|paper|pcs|20|80|4.5', 'Sticky notes 3x3|nota|paper|pads|24|96|3.2', 'Lever arch file|fail|files|pcs|20|80|6.9', 'Stapler|stapler|desk|pcs|5|20|14.9', 'Sticky tape|pita|desk|rolls|15|60|2.8', 'AA batteries|bateri|ink|packs|10|40|12.9', 'A4 envelopes|sampul|files|sheets|50|250|0.6', 'Whiteboard marker|marker|writing|pcs|20|80|3.9', 'Large paper clips|klip|desk|boxes|10|40|5.5', 'Scissors|gunting|desk|pcs|5|20|8.9', 'Storage box|kotak|files|pcs|8|30|11.5', 'Highlighter|marker|writing|pcs|20|80|2.6', 'Black pen|pen|writing|pens|50|200|1.2', 'Colour printer toner|dakwat|ink|units|3|9|268', 'A3 paper|kertas|paper|reams|6|24|27', 'Pocket file|fail|files|pcs|30|120|1.8', 'AAA batteries|bateri|ink|packs|10|40|12.9'];
        $stores = Location::where('stocked', true)->get();
        $items = [];
        foreach ($goods as $j => $g) {
            [$n, $p, $s, $u, $min, $max, $rm] = explode('|', $g);
            $i = $items[] = Item::create(['name' => $n, 'pic' => $p, 'shelf' => $s, 'unit' => $u, 'min' => $min, 'max' => $max, 'price' => sen($rm), 'supplier_id' => $sup[$p === 'dakwat' ? 7 : ($j % 4 ? 4 : 5)]->id]);
            foreach ($stores as $k => $l) {
                $f = $k ? .4 : 1;
                Carbon::setTestNow(Carbon::now()->subDays(40));
                StockDesk::receive($i, $l, (int) ceil($max * $f) + ($k ? $min : 0), kind: 'open');
                Carbon::setTestNow();
                if (($j * 3 + $k * 5) % 7 === 0) {
                    $q = Stock::where('item_id', $i->id)->where('location_id', $l->id)->value('qty');
                    StockDesk::count($i, $l, ($j + $k) % 4 ? max(1, (int) ($min * .5)) : 0);
                }
            }
        }
        for ($j = 0; $j < 70; $j++) {
            $i = $items[($j * 7) % 20];
            $l = $j % 3 ? $stores->firstWhere('kind', 'hq') : $stores[$j % $stores->count()];
            $n = 1 + $j % 4;
            if (Stock::where('item_id', $i->id)->where('location_id', $l->id)->value('qty') > $n + $i->min) {
                Carbon::setTestNow(Carbon::now()->subHours($j * 9));
                StockDesk::take($i, $l, $n, $people[($j * 11) % 40], null);
                Carbon::setTestNow();
            }
        }

        // Hantaran pembekal sepanjang tahun, kemudian habis digunakan.
        for ($j = 0; $j < 66; $j++) {
            $i = $items[($j * 3) % 20];
            $l = $stores[$j % 4 ? 0 : $j % $stores->count()];
            $n = max(2, (int) ceil($i->max * (.12 + ($j % 5) * .04)));
            Carbon::setTestNow(Carbon::now()->subDays(345 - $j * 5));
            StockDesk::receive($i, $l, $n, $i->supplier_id);
            Carbon::setTestNow(Carbon::now()->addDays(3));
            StockDesk::take($i, $l, $n, $people[($j * 13) % 40], null);
            Carbon::setTestNow();
        }

        // ---------- permohonan ----------
        $free = Asset::ready()->where('kind', '!=', 'router')->orderBy('id')->take(6)->get();
        $by = fn (int $i, \Closure $f) => (function () use ($people, $i, $f, $admin) {
            auth()->setUser($people[$i]);
            $a = $f($people[$i]);
            auth()->setUser($admin);

            return $a;
        })();
        $ok = function ($a, int $n = 1) {
            for (; $n > 0 && $a->refresh()->status === 'wait'; $n--) {
                Desk::approve($a, Desk::approvers($a)->first());
            }
        };
        $HQ = $loc[0];
        // Pastikan stok cukup untuk contoh permohonan.
        $pick = function (array $want) use ($items, $HQ) {
            $r = [];
            foreach ($want as $k => $n) {
                Stock::where('item_id', $items[$k]->id)->where('location_id', $HQ->id)->where('qty', '<', $n * 2)->increment('qty', $n * 2);
                $r[$items[$k]->id] = $n;
            }

            return $r;
        };
        $ok($by(9, fn ($u) => Desk::device($free[0], $u, today()->addDays(7))));
        $ok($by(18, fn ($u) => Desk::device($free[1], $u, null)));
        $ok($by(20, fn ($u) => Desk::licence(Licence::where('name', 'Figma')->first(), $u)), 2);
        $ok($by(16, fn ($u) => Desk::stationery($HQ, $u, $pick([1 => 40, 3 => 6, 8 => 2]))));
        $ok($by(13, fn ($u) => Desk::stationery($HQ, $u, $pick([13 => 6]))));
        $by(24, fn ($u) => Desk::stationery($HQ, $u, $pick([5 => 10, 14 => 4])));
        $by(12, fn ($u) => Desk::stationery($HQ, $u, $pick([7 => 5]), $loc[4]));
        $by(26, fn ($u) => Desk::device($free[2], $u, today()->addDays(14)));
        $ok($by(22, fn ($u) => Desk::device($free[3], $u, today()->addDays(30))), 2);
        $no = $by(17, fn ($u) => Desk::device($free[4], $u, null));
        Desk::reject($no->refresh(), Desk::approvers($no)->first(), 'The team already has a shared one.');

        // ---------- pelanggan lain untuk kawasan pemilik ----------
        app(Tenant::class)->id = null;
        foreach ([['Klinik Contoh Damai', 'Starter', 'month', 40], ['Maju Print Contoh', 'Starter', 'year', 220], ['Akademi Contoh', 'Growth', 'month', 160], ['Contoh Logistics', 'Growth', 'year', 300], ['Kumpulan Contoh', 'Enterprise', 'month', 120], ['Butik Contoh', 'Starter', 'month', 4], ['Studio Contoh', 'Growth', 'month', 11], ['Contoh Engineering', 'Growth', 'month', 75]] as $j => $c) {
            $u = AuthController::open(['plan' => Plan::where('name', $c[1])->value('id'), 'cycle' => $c[2], 'team' => $c[0], 'name' => 'Admin '.($j + 1), 'email' => 'c'.($j + 1).'@example.com', 'password' => 'password']);
            $x = $u->team;
            $x->forceFill(['created_at' => now()->subDays($c[3]), 'trial_ends_on' => now()->subDays($c[3])->addDays(14)])->save();
            $this->history($x->refresh());
        }
        app(Tenant::class)->id = $t->id;
        $this->history($t->refresh());
        Billing::bill($t->refresh());
        // Bank contoh, supaya butang bayar boleh dicuba. Ia ditolak dalam production.
        PayDesk::connect('demo', []);
        auth()->forgetUser();
    }

    /** Invois lama supaya carta ada isi. */
    private function history(Team $t): void
    {
        $from = $t->trial_ends_on->copy()->addDay();
        while ($from->lte(today())) {
            $to = $t->cycle === 'year' ? $from->copy()->addYear()->subDay() : $from->copy()->addMonth()->subDay();
            $late = $t->name === 'Contoh Engineering' && $to->gte(today());
            $b = $t->bills()->create(['number' => sprintf('AS-%05d', (Bill::max('id') ?? 0) + 1), 'plan_id' => $t->plan_id, 'plan' => $t->plan->name, 'cycle' => $t->cycle, 'amount' => $t->price, 'from_on' => $from, 'to_on' => $to, 'due_on' => $from, 'paid_at' => $late ? null : $from->copy()->addDays(2)->min(now())]);
            $b->forceFill(['created_at' => $from->copy()->subDays(7)])->save();
            $late || $t->update(['paid_until' => $to]);
            $from = $to->copy()->addDay();
        }
    }
}
