<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Licence;
use App\Models\Location;
use App\Models\Repair;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Setiap laporan pulangkan bentuk yang sama: tiles, cols, bars dan table.
 * Jadual yang dilihat, dicetak dan dieksport ialah jadual yang sama.
 */
class Report
{
    public const TABS = ['spending' => 'Spending', 'devices' => 'Devices', 'licences' => 'Licences', 'stationery' => 'Stationery', 'repairs' => 'Repairs'];

    private Carbon $from;

    private Carbon $to;

    private function __construct(private string $per, private ?int $place, private bool $links, ?Carbon $from, ?Carbon $to)
    {
        $t = today();
        [$this->from, $this->to] = match ($per) {
            'month' => [$t->copy()->startOfMonth(), $t], '90' => [$t->copy()->subDays(89), $t], 'year' => [$t->copy()->startOfYear(), $t],
            'last' => [$t->copy()->subYear()->startOfYear(), $t->copy()->subYear()->endOfYear()->startOfDay()],
            'own' => [$from, $to], default => [$t->copy()->startOfMonth()->subMonths(11), $t],
        };
    }

    public static function make(Request $r): array
    {
        $d = validator($r->only('from', 'to', 'place'), ['from' => 'nullable|date|after:1990-01-01', 'to' => 'nullable|date|before:+1 year', 'place' => 'nullable|integer'])->valid();
        $tab = is_string($r->input('tab')) && isset(self::TABS[$r->input('tab')]) ? $r->input('tab') : 'spending';
        $per = in_array($r->input('per'), ['month', '90', 'year', 'last', 'own'], true) ? $r->input('per') : '12';
        $to = empty($d['to']) ? today() : Carbon::parse($d['to'])->startOfDay();
        $from = empty($d['from']) ? $to->copy()->startOfMonth() : Carbon::parse($d['from'])->startOfDay();
        $from->gt($to) && [$from, $to] = [$to, $from];
        $place = $tab === 'licences' || empty($d['place']) ? null : Location::find($d['place']);
        $x = new self($per, $place?->id, $r->user()->isAdmin(), $from, $to);

        return $x->$tab() + ['tab' => $tab, 'per' => $per, 'from' => $x->from, 'to' => $x->to, 'place' => $place, 'dated' => ! in_array($tab, ['devices', 'licences'], true), 'cols' => null, 'life' => null];
    }

    // ---------- belanja ----------

    private function spending(): array
    {
        $rows = Spend::rows($this->from, $this->to, $this->place);
        $by = $rows->groupBy('kind')->map->sum('v');
        $all = $rows->sum('v');
        $lines = array_filter(Spend::LINES, fn ($k) => ! $this->place || $k !== 'licences', ARRAY_FILTER_USE_KEY);
        $days = (int) $this->from->diffInDays($this->to) + 1;
        $old = Spend::rows($this->from->copy()->subDays($days), $this->from->copy()->subDay(), $this->place)->sum('v');
        $cols = Spend::fill($this->from, $this->to, $rows);
        $names = Supplier::pluck('name', 'id');

        return [
            'tiles' => array_values(array_map(fn ($k, $l) => [$l[2], $l[3], rm(self::whole($by[$k] ?? 0)), __($l[0]), $l[1]], array_keys($lines), $lines)),
            'cols' => ['title' => __('Spending'), 'big' => rm($all), 'note' => $this->place ? __('Licences belong to the whole company, so they are left out.') : ($old && $all ? self::versus($all, $old) : null), 'lines' => $lines, 'rows' => $cols],
            'bars' => [self::bars(__('By supplier'), 'a-lori', $rows->groupBy('s')->map(fn ($g, $s) => [$names[$s] ?? __('No supplier'), $g->sum('v'), $this->links && $s ? route('suppliers.show', $s) : null])->values())],
            'table' => [
                'title' => __('Spending by period'), 'head' => [[__('Period'), 'text'], ...array_values(array_map(fn ($l) => [__($l[0]), 'rm'], $lines)), [__('Total'), 'rm']],
                'rows' => array_values(array_map(fn ($c) => ['cells' => [$c['label'], ...array_map(fn ($k) => $c['by'][$k] ?? 0, array_keys($lines)), $c['sum']]], array_reverse($cols))),
                'sum' => [__('Total'), ...array_map(fn ($k) => $by[$k] ?? 0, array_keys($lines)), $all],
            ],
        ];
    }

    private static function versus(int $now, int $old): string
    {
        $p = (int) round(($now - $old) / $old * 100);

        return $p === 0 ? __('About the same as the period before') : __($p > 0 ? ':n% more than the period before' : ':n% less than the period before', ['n' => number_format(abs($p))]);
    }

    // ---------- peranti ----------

    private function devices(): array
    {
        $all = Asset::alive()->when($this->place, fn ($q) => $q->where('location_id', $this->place))->leftJoin('users', 'users.id', '=', 'assets.user_id')->select('assets.id', 'assets.name', 'assets.tag', 'assets.kind', 'assets.price', 'assets.bought_on', 'assets.life', 'assets.location_id', 'assets.user_id', 'users.department', 'users.name as holder')->get();
        $places = Location::pluck('name', 'id');
        $now = [];
        $ends = [];
        foreach ($all as $a) {
            $now[$a->id] = $a->value();
            $ends[$a->id] = $a->bought_on?->copy()->addYears($a->life);
        }
        $worth = array_sum($now);
        $paid = (int) $all->sum('price');
        $group = fn ($f) => $all->groupBy($f)->map(fn ($g) => [null, $g->sum(fn ($a) => $now[$a->id]), null, $g->count()]);
        $soon = today()->addYear();
        $life = [['Ended', 'red'], ['Under 1 year left', 'warn'], ['1 to 2 years left', 'c1'], ['Over 2 years left', 'ok']];
        $lifeN = array_map(fn ($l) => ['label' => __($l[0]), 'c' => $l[1], 'n' => 0, 'v' => 0], $life);
        foreach ($all as $a) {
            $e = $ends[$a->id];
            $k = match (true) {
                ! $e || $e->gt(today()->addYears(2)) => 3, $e->gt($soon) => 2, $e->gt(today()) => 1, default => 0
            };
            $lifeN[$k]['n']++;
            $lifeN[$k]['v'] += $a->price;
        }
        $old = $all->filter(fn ($a) => $ends[$a->id]?->lte($soon))->sortBy(fn ($a) => $ends[$a->id]->timestamp);

        return [
            'tiles' => [['i-laptop', 'blue', number_format($all->count()), __('Devices')], ['a-wang', 'green', rm(self::whole($worth)), __('Current value')], ['a-kad', 'orange', rm(self::whole($paid)), __('Purchase price')], ['a-jam', 'violet', rm(self::whole($paid - $worth)), __('Depreciation')]],
            'life' => $lifeN,
            'bars' => [
                self::bars(__('Value by location'), 'b-hq', $group('location_id')->map(fn ($x, $k) => [$places[$k], $x[1], $this->links ? route('assets', ['place' => $k]) : null, $x[3]])->values()),
                self::bars(__('Value by department'), 'f-l1', $group(fn ($a) => $a->user_id ? ($a->department ?: '-') : '')->map(fn ($x, $k) => [$k === '' ? __('Not in use') : ($k === '-' ? __('No department') : __($k)), $x[1], null, $x[3]])->values()),
                self::bars(__('Value by type'), 'i-skrin', $group('kind')->map(fn ($x, $k) => [__(config("asetra.kinds.$k.0")), $x[1], null, $x[3]])->values()),
            ],
            'table' => [
                'title' => __('Devices to replace within a year'), 'none' => __('No device ends its useful life within a year.'),
                'head' => [[__('Device'), 'text'], [__('Tag'), 'text'], [__('Location'), 'text'], [__('Holder'), 'text'], [__('Life ends'), 'date'], [__('Purchase price'), 'rm'], [__('Current value'), 'rm']],
                'rows' => $old->map(fn ($a) => ['art' => "i-$a->kind", 'url' => $this->links ? route('assets.show', $a->id) : null, 'cells' => [$a->name, $a->tag, $places[$a->location_id], $a->holder, $ends[$a->id]->toDateString(), $a->price, $now[$a->id]]])->values()->all(),
                'sum' => $old->isEmpty() ? null : [__('Total'), null, null, null, null, (int) $old->sum('price'), $old->sum(fn ($a) => $now[$a->id])],
            ],
        ];
    }

    // ---------- lesen ----------

    private function licences(): array
    {
        $all = Licence::withCount('users')->with('supplier')->orderBy('name')->get();
        $idle = fn ($l) => max(0, $l->seats - $l->users_count) * (int) round($l->cost / max(1, $l->seats));
        $from = today()->startOfMonth();
        $cols = Spend::buckets($from, $from->copy()->addMonths(11)->endOfMonth());
        foreach ($all as $l) {
            $k = $l->ends_on?->copy()->startOfMonth()->toDateString();
            if ($k && isset($cols[$k]) && $l->cost) {
                $cols[$k]['by']['licences'] = ($cols[$k]['by']['licences'] ?? 0) + $l->cost;
                $cols[$k]['sum'] += $l->cost;
            }
        }
        $waste = $all->sum($idle);
        $url = fn ($l) => $this->links ? route('licences.show', $l) : null;

        return [
            'tiles' => [['i-lesen', 'rose', rm(self::whole((int) $all->sum('cost'))), __('Yearly cost')], ['f-l1', 'blue', number_format($all->sum('users_count')).' / '.number_format($all->sum('seats')), __('Seats used')], ['a-wang', 'amber', rm(self::whole($waste)), __('Paid for empty seats')], ['a-jam', 'violet', number_format($all->filter(fn ($l) => $l->ends_on && $l->ends_on->lte(today()->addDays(90)))->count()), __('To renew in 90 days')]],
            'cols' => ['title' => __('Renewals in the next 12 months'), 'big' => rm(array_sum(array_column($cols, 'sum'))), 'note' => null, 'lines' => ['licences' => Spend::LINES['licences']], 'rows' => $cols],
            'bars' => [self::bars(__('Cost of empty seats'), 'i-lesen', $all->map(fn ($l) => [$l->name, $idle($l), $url($l)]))],
            'table' => [
                'title' => __('All licences'), 'none' => __('No licences yet'), 'head' => [[__('Licence'), 'text'], [__('Supplier'), 'text'], [__('Seats used'), 'int'], [__('Seats'), 'int'], [__('Yearly cost'), 'rm'], [__('Cost per seat'), 'rm'], [__('Empty seats cost'), 'rm'], [__('Expires on'), 'date']],
                'rows' => $all->sortByDesc($idle)->map(fn ($l) => ['mono' => [$l->mono(), $l->id % 6], 'url' => $url($l), 'cells' => [$l->name, $l->supplier?->name, $l->users_count, $l->seats, $l->cost, (int) round($l->cost / max(1, $l->seats)), $idle($l), $l->ends_on?->toDateString()]])->values()->all(),
                'sum' => $all->isEmpty() ? null : [__('Total'), null, $all->sum('users_count'), $all->sum('seats'), $all->sum('cost'), null, $waste, null],
            ],
        ];
    }

    // ---------- alat tulis ----------

    private function stationery(): array
    {
        $q = fn (string $k) => StockMove::where('stock_moves.kind', $k)->whereBetween('stock_moves.created_at', [$this->from, $this->to->copy()->endOfDay()])->when($this->place, fn ($x) => $x->where('location_id', $this->place));
        $used = $q('take')->selectRaw('date(created_at) d, sum(value) v')->groupBy('d')->toBase()->get()->map(fn ($r) => (object) ['kind' => 'stationery', 'd' => $r->d, 'v' => (int) $r->v]);
        $dept = $q('take')->selectRaw('department, sum(value) v')->groupBy('department')->toBase()->get();
        $by = $q('take')->selectRaw('location_id, sum(value) v')->groupBy('location_id')->toBase()->pluck('v', 'location_id');
        $names = Location::pluck('name', 'id');
        $item = fn ($k) => $q($k)->selectRaw('item_id, sum(qty) n, sum(value) v')->groupBy('item_id')->toBase()->get()->keyBy('item_id');
        $out = $item('take');
        $in = $item('receive');
        $lost = (int) $q('count')->where('qty', '<', 0)->sum('value');
        $stock = Stock::when($this->place, fn ($x) => $x->where('location_id', $this->place))->with('item')->get()->groupBy('item_id');
        $rows = $stock->filter(fn ($g, $id) => $g[0]->item->active || isset($out[$id]) || isset($in[$id]))->map(function ($g, $id) use ($out, $in) {
            $i = $g[0]->item;

            return ['art' => "i-$i->pic", 'url' => $this->links ? route('stationery.show', [$id, 'at' => $this->place ?? $g->sortByDesc('qty')->first()->location_id]) : null, 'cells' => [$i->name, $i->unitName(), -(int) ($out[$id]->n ?? 0), (int) ($out[$id]->v ?? 0), (int) ($in[$id]->n ?? 0), (int) ($in[$id]->v ?? 0), (int) $g->sum('qty'), (int) $g->sum('qty') * $i->price]];
        })->sortBy([fn ($a, $b) => $b['cells'][3] <=> $a['cells'][3] ?: strcmp($a['cells'][0], $b['cells'][0])])->values()->all();
        $sum = fn ($k) => array_sum(array_map(fn ($r) => $r['cells'][$k], $rows));
        $bars = [self::bars(__('Used by department'), 'f-l1', $dept->map(fn ($r) => [$r->department ? __($r->department) : __('No department'), (int) $r->v, null]))];
        if (! $this->place) {
            $bars[] = self::bars(__('Used by location'), 'b-hq', $by->map(fn ($v, $k) => [$names[$k], (int) $v, $this->links ? route('stationery', ['at' => $k]) : null])->values());
        }

        return [
            'tiles' => [['i-pen', 'green', rm(self::whole((int) $used->sum('v'))), __('Used')], ['i-kotak', 'amber', rm(self::whole((int) $in->sum('v'))), __('Received')], ['i-buku', 'blue', rm(self::whole($sum(7))), __('In store now')], ['a-lewat', 'rose', rm(self::whole($lost)), __('Missing at count')]],
            'cols' => ['title' => __('Stationery used'), 'big' => rm((int) $used->sum('v')), 'note' => null, 'lines' => ['stationery' => Spend::LINES['stationery']], 'rows' => Spend::fill($this->from, $this->to, $used)],
            'bars' => $bars,
            'table' => [
                'title' => __('Every item'), 'none' => __('No stationery yet'), 'head' => [[__('Item'), 'text'], [__('Unit'), 'text'], [__('Used'), 'int'], [__('Used value'), 'rm'], [__('Received'), 'int'], [__('Received value'), 'rm'], [__('In store'), 'int'], [__('Stock value'), 'rm']],
                'rows' => $rows, 'sum' => $rows ? [__('Total'), null, null, $sum(3), null, $sum(5), null, $sum(7)] : null,
            ],
        ];
    }

    // ---------- servis ----------

    private function repairs(): array
    {
        $all = Repair::where('status', 'done')->whereBetween('done_at', [$this->from, $this->to->copy()->endOfDay()])->when($this->place, fn ($q) => $q->whereHas('asset', fn ($a) => $a->where('location_id', $this->place)))->with(['asset.location', 'supplier'])->get();
        $open = Repair::where('status', '!=', 'done')->when($this->place, fn ($q) => $q->whereHas('asset', fn ($a) => $a->where('location_id', $this->place)))->count();
        $days = $all->isEmpty() ? null : (int) round($all->avg(fn ($r) => $r->created_at->diffInDays($r->done_at)));
        $cost = (int) $all->sum('cost');
        $rows = $all->groupBy('asset_id')->map(function (Collection $g) {
            $a = $g[0]->asset;
            $c = (int) $g->sum('cost');

            return ['art' => "i-$a->kind", 'url' => $this->links ? route('assets.show', $a) : null, 'cells' => [$a->name, $a->tag, $a->location->name, $g->count(), $c, $a->price, $a->price ? (int) round($c / $a->price * 100) : null]];
        })->sortByDesc(fn ($r) => $r['cells'][4])->values()->all();

        return [
            'tiles' => [['a-alat', 'violet', rm(self::whole($cost)), __('Repair cost')], ['a-ok', 'green', number_format($all->count()), __('Repairs done')], ['a-jam', 'amber', $days === null ? '-' : trans_choice('{0} Same day|{1} 1 day|[2,*] :n days', $days, ['n' => $days]), __('Average time to finish')], ['i-pelayan', 'blue', number_format($open), __('Not finished yet')]],
            'cols' => ['title' => __('Repair cost'), 'big' => rm($cost), 'note' => null, 'lines' => ['repairs' => Spend::LINES['repairs']], 'rows' => Spend::fill($this->from, $this->to, $all->map(fn ($r) => (object) ['kind' => 'repairs', 'd' => $r->done_at->toDateString(), 'v' => $r->cost]))],
            'bars' => [
                self::bars(__('By repair shop'), 'a-lori', $all->groupBy('supplier_id')->map(fn ($g) => [$g[0]->supplier?->name ?? __('No supplier'), (int) $g->sum('cost'), $this->links && $g[0]->supplier_id ? route('suppliers.show', $g[0]->supplier_id) : null])->values()),
                self::bars(__('By device type'), 'i-skrin', $all->groupBy(fn ($r) => $r->asset->kind)->map(fn ($g, $k) => [__(config("asetra.kinds.$k.0")), (int) $g->sum('cost'), null])->values()),
            ],
            'table' => [
                'title' => __('Repair cost by device'), 'none' => __('No repairs were finished in this period.'), 'head' => [[__('Device'), 'text'], [__('Tag'), 'text'], [__('Location'), 'text'], [__('Repairs'), 'int'], [__('Repair cost'), 'rm'], [__('Purchase price'), 'rm'], [__('Cost against price'), 'pct']],
                'rows' => $rows, 'sum' => $rows ? [__('Total'), null, null, $all->count(), $cost, null, null] : null,
            ],
        ];
    }

    // ---------- alat ----------

    private static function whole(int $sen): int
    {
        return intdiv($sen, 100) * 100;
    }

    /**
     * Tujuh terbesar, selebihnya digabung supaya carta kekal pendek walau berapa banyak pun.
     *
     * @param  Collection<int,array{0:string,1:int,2:?string,3?:int}>  $rows
     */
    private static function bars(string $title, string $art, Collection $rows): array
    {
        $rows = $rows->filter(fn ($r) => $r[1] > 0)->sortByDesc(fn ($r) => $r[1])->values();
        $rest = $rows->slice(7);
        if ($rest->count() > 1) {
            $rows = $rows->take(7)->push([__(':n others', ['n' => $rest->count()]), $rest->sum(fn ($r) => $r[1]), null, $rest->sum(fn ($r) => $r[3] ?? 0) ?: null]);
        }

        return ['title' => $title, 'art' => $art, 'rows' => $rows->all(), 'max' => max(1, $rows->max(fn ($r) => $r[1]) ?? 1), 'sum' => max(1, $rows->sum(fn ($r) => $r[1]))];
    }
}
