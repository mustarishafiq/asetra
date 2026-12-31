<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Desk;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Masuk daripada Excel atau CSV. Semua baris betul baru disimpan, supaya fail boleh dihantar semula tanpa pendua. */
class ImportController extends Controller
{
    private const MAX = 2000;

    private const HEAD = [
        'assets' => ['Name', 'Type', 'Tag', 'Serial', 'Location', 'Price', 'Bought on', 'Staff no', 'Supplier'],
        'staff' => ['Name', 'Staff no', 'Department', 'Email', 'Location'],
    ];

    public function show(string $what)
    {
        return view('import', ['what' => $what, 'head' => self::HEAD[$what], 'max' => self::MAX, 'places' => Location::orderBy('name')->pluck('name')]);
    }

    public function sample(string $what)
    {
        $l = Location::orderBy('id')->value('name');

        return Sheet::csv("sample-$what", self::HEAD[$what], $what === 'assets'
            ? [['MacBook Air 13', 'Laptop', '', 'C02XK1', $l, '4999.00', '2026-03-14', '', 'Contoh Komputer Sdn Bhd'], ['Dell P2422H', 'Screen', 'PJ-0101', '', $l, '650', '', '', '']]
            : [['Aina Rahman', 'S-1001', 'Marketing', '', $l], ['Daniel Lim', 'S-1002', 'Accounts', 'daniel@example.com', $l]]);
    }

    public function save(Request $r, string $what)
    {
        $r->validate(['file' => 'required|file|max:5120|extensions:xlsx,csv,txt'], ['file.required' => __('Choose a file.')]);
        $rows = Sheet::read($r->file('file'), self::MAX);
        $rows || Desk::no('file', __('This file has no rows.'));
        array_key_exists('name', $rows[0]) || Desk::no('file', __('The first row must have the column names. Download the sample to see them.'));
        $bad = [];
        $n = DB::transaction(function () use ($r, $what, $rows, &$bad) {
            $n = $what === 'assets' ? $this->assets($r, $rows, $bad) : $this->staff($r, $rows, $bad);
            // Satu baris salah, semua dibatalkan.
            $bad && Desk::no('file', __('Nothing was added. Fix these rows and send the file again:').' '.implode(' ', array_slice($bad, 0, 8)).(count($bad) > 8 ? ' '.__('and :n more', ['n' => count($bad) - 8]) : ''));

            return $n;
        });

        return siap($what === 'assets' ? __(':n devices added.', ['n' => $n]) : __(':n staff added.', ['n' => $n]), $what === 'assets' ? route('assets') : route('settings.staff'));
    }

    private static function row(int $i, string $why): string
    {
        return __('Row :n: :why', ['n' => $i + 2, 'why' => $why]);
    }

    private static function places(): array
    {
        return Location::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [Str::lower($n) => $id])->all();
    }

    private function assets(Request $r, array $rows, array &$bad): int
    {
        $room = $r->user()->team->room('assets');
        $room !== null && count($rows) > $room && Desk::no('file', __('Your plan has room for :n more assets. Change the plan to add more.', ['n' => $room]));
        $kinds = [];
        foreach (config('asetra.kinds') as $k => $v) {
            $kinds[$k] = $kinds[Str::lower($v[0])] = $kinds[Str::lower(__($v[0], [], 'ms'))] = $k;
        }
        $places = self::places();
        $staff = User::ours()->where('active', true)->whereNotNull('staff_no')->pluck('id', 'staff_no')->mapWithKeys(fn ($id, $n) => [Str::lower($n) => $id])->all();
        $tags = Asset::pluck('tag')->flip()->all();
        $next = [];
        foreach ($rows as $i => $x) {
            $kind = $kinds[Str::lower($x['type'] ?? '')] ?? null;
            $place = ($x['location'] ?? '') === '' ? reset($places) : ($places[Str::lower($x['location'])] ?? null);
            $who = ($x['staffno'] ?? '') === '' ? null : ($staff[Str::lower($x['staffno'])] ?? false);
            $tag = Str::upper($x['tag'] ?? '');
            $date = $this->date($x['boughton'] ?? '');
            $why = match (true) {
                $x['name'] === '' || mb_strlen($x['name']) > 80 => __('check the name.'), ! $kind => __('type ":x" is not known.', ['x' => $x['type'] ?? '']), ! $place => __('location ":x" does not exist.', ['x' => $x['location']]),
                $who === false => __('no staff has the number ":x".', ['x' => $x['staffno']]), $tag !== '' && isset($tags[$tag]) => __('tag :x is already used.', ['x' => $tag]), $tag !== '' && ! preg_match('/^[A-Z0-9][A-Z0-9\-\/.]{0,19}$/', $tag) => __('check the tag.'),
                $date === false => __('check the date.'), ! is_numeric(str_replace([',', 'RM', ' '], '', ($x['price'] ?? '') ?: '0')) || sen($x['price'] ?? 0) < 0 || sen($x['price'] ?? 0) > 1000000000 => __('check the price.'), default => null,
            };
            if ($why) {
                $bad[] = self::row($i, $why);

                continue;
            }
            if ($tag === '') {
                do {
                    $p = config("asetra.kinds.$kind.2");
                    $next[$p] = ($next[$p] ?? (int) substr(Asset::nextTag($kind), strlen($p) + 1) - 1) + 1;
                    $tag = sprintf('%s-%04d', $p, $next[$p]);
                } while (isset($tags[$tag]));
            }
            $tags[$tag] = 1;
            if ($bad) {
                continue;
            }
            $a = Asset::create(['name' => $x['name'], 'kind' => $kind, 'tag' => $tag, 'serial' => mb_substr($x['serial'] ?? '', 0, 80) ?: null, 'location_id' => $place, 'price' => sen($x['price'] ?? 0), 'bought_on' => $date, 'supplier_id' => Supplier::named(mb_substr($x['supplier'] ?? '', 0, 80), 'devices')?->id, 'life' => config("asetra.kinds.$kind.3")] + ($who ? ['user_id' => $who, 'status' => 'used', 'lent_on' => today()] : []));
            $a->log('add');
            $who && $a->log('give', User::find($who));
        }

        return count($rows);
    }

    private function staff(Request $r, array $rows, array &$bad): int
    {
        $room = $r->user()->team->room('staff');
        $room !== null && count($rows) > $room && Desk::no('file', __('Your plan has room for :n more staff. Change the plan to add more.', ['n' => $room]));
        $places = self::places();
        $nos = User::ours()->whereNotNull('staff_no')->pluck('staff_no')->mapWithKeys(fn ($n) => [Str::lower($n) => 1])->all();
        $mail = User::whereIn('email', array_filter(array_map(fn ($x) => Str::lower($x['email'] ?? ''), $rows)))->pluck('email')->flip()->all();
        foreach ($rows as $i => $x) {
            $no = $x['staffno'] ?? '';
            $e = Str::lower($x['email'] ?? '');
            $place = ($x['location'] ?? '') === '' ? null : ($places[Str::lower($x['location'])] ?? false);
            $why = match (true) {
                $x['name'] === '' || mb_strlen($x['name']) > 80 => __('check the name.'), $place === false => __('location ":x" does not exist.', ['x' => $x['location']]), mb_strlen($no) > 30 => __('check the staff number.'), $no !== '' && isset($nos[Str::lower($no)]) => __('staff number :x is already used.', ['x' => $no]),
                $e !== '' && Validator::make(['e' => $e], ['e' => 'email|max:190'])->fails() => __('check the email.'), $e !== '' && isset($mail[$e]) => __('email :x is already used.', ['x' => $e]), default => null,
            };
            if ($why) {
                $bad[] = self::row($i, $why);

                continue;
            }
            $no !== '' && $nos[Str::lower($no)] = 1;
            $e !== '' && $mail[$e] = 1;
            $bad || User::create(['team_id' => $r->user()->team_id, 'name' => $x['name'], 'staff_no' => $no ?: null, 'department' => mb_substr($x['department'] ?? '', 0, 60) ?: null, 'email' => $e ?: null, 'location_id' => $place]);
        }

        return count($rows);
    }

    /** Terima 2026-03-14 atau 14/3/2026. */
    private function date(string $x): \DateTimeInterface|null|false
    {
        if ($x === '') {
            return null;
        }
        if (preg_match('~^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$~', $x, $m)) {
            [$y, $b, $h] = [$m[3], $m[2], $m[1]];
        } elseif (preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})$~', $x, $m)) {
            [$y, $b, $h] = [$m[1], $m[2], $m[3]];
        } else {
            return false;
        }

        return checkdate((int) $b, (int) $h, (int) $y) && ($d = today()->setDate((int) $y, (int) $b, (int) $h))->lte(today()) ? $d : false;
    }
}
