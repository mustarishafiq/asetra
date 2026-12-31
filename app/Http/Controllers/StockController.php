<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Location;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Desk;
use App\Support\Sheet;
use App\Support\StockDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StockController extends Controller
{
    /** @return Collection<int,Location> stor yang boleh dilihat orang ini. Staf cawangan guna stor cawangannya. */
    private function places(User $u): Collection
    {
        $all = Location::where('stocked', true)->orderByRaw("kind = 'hq' desc")->orderBy('name')->get();
        $own = $all->where('id', $u->location_id)->values();

        return $u->isAdmin() || $own->isEmpty() ? $all : $own;
    }

    private function at(Request $r, ?Collection $places = null): ?Location
    {
        $p = $places ?? $this->places($r->user());

        return $p->firstWhere('id', $r->integer('at')) ?? $p->firstWhere('id', $r->user()->location_id) ?? $p->first();
    }

    public function index(Request $r)
    {
        $places = $this->places($r->user());
        $at = $this->at($r, $places);
        $q = cari($r);
        $base = fn () => Stock::where('location_id', $at?->id)->whereHas('item', fn ($i) => $i->where('active', true));

        $keeps = $r->user()->keeps($at);
        // Ringkasan hanya untuk penjaga stor. Staf biasa terus ke senarai barang.
        $more = $keeps ? $this->sum($at, $base()->low()->with('item')->get()) : [];

        return view('stock.index', $more + [
            'at' => $at, 'places' => $places, 'keeps' => $keeps, 'low' => $at ? $base()->low()->count() : 0, 'total' => $base()->count(),
            'rows' => $base()->whereHas('item', fn ($i) => $i->whereRaw("name like ? escape '!'", [seperti($q)])->when(is_string($r->input('shelf')) && isset(config('asetra.shelves')[$r->input('shelf')]), fn ($x) => $x->where('shelf', $r->input('shelf'))))
                ->when($r->boolean('low'), fn ($x) => $x->low())->with('item')->orderBy(Item::select('name')->whereColumn('items.id', 'stocks.item_id'))->paginate(24)->withQueryString(),
        ]);
    }

    /** Barang yang perlu dibeli dan kegunaan 30 hari bagi satu stor. */
    private function sum(Location $at, Collection $low): array
    {
        $take = StockMove::where('location_id', $at->id)->where('kind', 'take')->where('created_at', '>=', now()->subDays(30));
        $all = (clone $take)->selectRaw('department, sum(value) v')->groupBy('department')->orderByDesc('v')->pluck('v', 'department')->map(fn ($v) => abs((int) $v))->filter()->mapWithKeys(fn ($v, $d) => [$d ? __($d) : __('No department') => $v])->sortDesc();
        $rest = $all->slice(6)->isNotEmpty() ? $all->slice(5)->sum() : 0;

        return ['lows' => $low->sortBy(fn ($s) => [$s->free() > 0, $s->free() / max(1, $s->item->min)])->take(8)->values(), 'refill' => $low->sum(fn ($s) => $s->want() * $s->item->price), 'spent' => $all->sum(),
            'depts' => $rest ? $all->take(5)->put(__('Other departments'), $rest) : $all, 'most' => (clone $take)->with('item')->selectRaw('item_id, -sum(qty) n')->groupBy('item_id')->orderByDesc('n')->take(3)->get()];
    }

    /** Ringkasan semua cawangan. */
    public function branches(Request $r)
    {
        $month = StockMove::where('kind', 'take')->where('created_at', '>=', now()->startOfMonth());
        $low = Stock::low()->selectRaw('location_id, count(*) n')->groupBy('location_id')->pluck('n', 'location_id');
        $used = (clone $month)->selectRaw('location_id, sum(value) v')->groupBy('location_id')->pluck('v', 'location_id');

        return view('stock.branches', ['low' => $low, 'used' => $used, 'depts' => $r->user()->isAdmin() ? (clone $month)->selectRaw('department, sum(value) v')->groupBy('department')->orderByDesc('v')->pluck('v', 'department') : collect(),
            'value' => Stock::join('items', 'items.id', '=', 'stocks.item_id')->selectRaw('stocks.location_id, sum(stocks.qty * items.price) v')->groupBy('stocks.location_id')->pluck('v', 'location_id'),
            'rows' => $this->places($r->user())->filter(fn ($l) => cari($r) === '' || mb_stripos($l->name, cari($r)) !== false)->sortByDesc(fn ($l) => $low[$l->id] ?? 0)]);
    }

    public function exporting(Request $r)
    {
        return view('stock.export', ['places' => $this->places($r->user())->filter(fn ($l) => $r->user()->keeps($l))->values(), 'at' => $r->integer('at')]);
    }

    /** Stok sekarang atau setiap pergerakan. Ketua cawangan hanya dapat cawangannya. */
    public function export(Request $r)
    {
        $d = $r->validate(['what' => 'required|in:stock,moves', 'at' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $places = $this->places($r->user())->filter(fn ($l) => $r->user()->keeps($l))->pluck('name', 'id');
        $ids = empty($d['at']) ? $places->keys() : $places->keys()->intersect([(int) $d['at']]);
        if ($d['what'] === 'stock') {
            return Sheet::csv('stationery', [__('Location'), __('Item'), __('Category'), __('Unit'), __('In store'), __('Reserved'), __('Minimum level'), __('Fill up to'), __('Unit price'), __('Stock value'), __('Status'), __('Usual supplier')],
                Stock::whereIn('location_id', $ids)->with('item.supplier')->get()->filter(fn ($s) => $s->item->active)->sortBy(fn ($s) => $places[$s->location_id].'|'.$s->item->name)->map(fn ($s) => [$places[$s->location_id], $s->item->name, __(config("asetra.shelves.{$s->item->shelf}.0")), $s->item->unitName(), $s->qty, $s->held, $s->item->min, $s->item->max, Sheet::rm($s->item->price), Sheet::rm($s->qty * $s->item->price), $s->isLow() ? ($s->free() ? __('Low stock') : __('Out of stock')) : __('Enough'), $s->item->supplier?->name]));
        }

        return Sheet::csv('stationery-moves', [__('Date'), __('Location'), __('Item'), __('What happened'), __('Quantity'), __('Unit'), __('Left'), __('Value'), __('Person'), __('Department'), __('Supplier')],
            StockMove::whereIn('location_id', $ids)->when($d['from'] ?? null, fn ($q, $x) => $q->whereDate('created_at', '>=', $x))->when($d['to'] ?? null, fn ($q, $x) => $q->whereDate('created_at', '<=', $x))->with(['item', 'user', 'supplier'])->orderBy('id')->lazy()
                ->map(fn ($m) => [$m->created_at->format('Y-m-d H:i'), $places[$m->location_id], $m->item->name, $m->name(), $m->qty, $m->item->unitName(), $m->left, Sheet::rm($m->value), $m->user?->name, $m->department ? __($m->department) : null, $m->supplier?->name]));
    }

    // ---------- ambil ----------

    /** Isi troli dari browser dipaparkan semula dengan harga dan baki sebenar. */
    public function basket(Request $r)
    {
        $at = $this->at($r) ?? abort(404);
        $want = array_filter(array_map('intval', array_filter((array) $r->input('items'), 'is_scalar')), fn ($n) => $n > 0);
        $rows = Stock::where('location_id', $at->id)->whereIn('item_id', array_keys($want))->with('item')->get();
        $total = $rows->sum(fn ($s) => min($want[$s->item_id], $s->free()) * $s->item->price);

        return view('stock.take', ['at' => $at, 'rows' => $rows, 'want' => $want, 'total' => $total, 'me' => $r->user(), 'pick' => $r->user()->keeps($at), 'steps' => Desk::steps('stationery', $total)]);
    }

    public function take(Request $r)
    {
        $d = $r->validate(['at' => 'required|integer', 'items' => 'required|array|max:100', 'items.*' => 'nullable|integer|min:0|max:100000', 'user_id' => 'nullable|integer'], ['items.required' => __('Pick at least one item.')]);
        $at = $this->places($r->user())->firstWhere('id', (int) $d['at']) ?? abort(404);
        $u = $r->user();
        if ($u->keeps($at) && ! empty($d['user_id'])) {
            $u = User::ours()->where('active', true)->find($d['user_id']) ?? Desk::no('user_id', __('Choose a person.'));
        }
        $a = Desk::stationery($at, $u, $d['items']);

        return siap($a->status === 'yes' ? __('Recorded. You can take the items now.') : __('Sent for approval. The items are reserved.'), $a->status === 'yes' ? route('stationery', ['at' => $at->id]) : route('approvals', ['turn' => 'open']));
    }

    // ---------- satu barang ----------

    public function show(Request $r, Item $item)
    {
        $at = $this->at($r) ?? abort(404);
        $rows = Stock::where('item_id', $item->id)->with('location')->get()->filter(fn ($s) => $s->location->stocked)->sortByDesc(fn ($s) => $s->location_id === $at->id)->values();
        $uses = StockMove::where('item_id', $item->id)->where('kind', 'take')->where('created_at', '>=', now()->subDays(90))->when(! $r->user()->isAdmin(), fn ($q) => $q->where('location_id', $at->id))->selectRaw('department, -sum(qty) n')->groupBy('department')->orderByDesc('n')->take(5)->pluck('n', 'department');

        return view('stock.show', ['i' => $item->load('supplier'), 'at' => $at, 's' => $rows->firstWhere('location_id', $at->id) ?? new Stock(['item_id' => $item->id, 'location_id' => $at->id, 'qty' => 0, 'held' => 0]), 'rows' => $rows, 'uses' => $uses, 'keeps' => $r->user()->keeps($at),
            'do' => in_array($r->input('do'), ['receive', 'count', 'move'], true) ? $r->input('do') : null, 'log' => StockMove::where('item_id', $item->id)->where('location_id', $at->id)->with(['user', 'supplier'])->latest('id')->take(12)->get()]);
    }

    private function mine(Request $r): Location
    {
        $l = Location::where('stocked', true)->findOrFail($r->integer('at'));
        abort_unless($r->user()->keeps($l), 403);

        return $l;
    }

    public function receive(Request $r, Item $item)
    {
        $d = $r->validate(['qty' => 'required|integer|min:1|max:100000']);
        StockDesk::receive($item, $l = $this->mine($r), (int) $d['qty'], Supplier::from($r, 'stationery'));

        return siap(__(':n added to :place.', ['n' => $item->count((int) $d['qty']), 'place' => $l->name]));
    }

    public function count(Request $r, Item $item)
    {
        $d = $r->validate(['qty' => 'required|integer|min:0|max:100000']);
        StockDesk::count($item, $this->mine($r), (int) $d['qty']);

        return siap(__('Count updated.'));
    }

    /** Pindah antara cawangan. Ketua cawangan mesti salah satu pihak. */
    public function move(Request $r, Item $item)
    {
        $store = Rule::exists('locations', 'id')->where('team_id', $item->team_id)->where('stocked', true);
        $d = $r->validate(['at' => ['required', $store], 'to' => ['required', 'different:at', $store], 'qty' => 'required|integer|min:1|max:100000']);
        $from = Location::findOrFail($d['at']);
        $to = Location::findOrFail($d['to']);
        abort_unless($r->user()->keeps($from) || $r->user()->keeps($to), 403);
        $a = Desk::stationery($from, $r->user(), [$item->id => (int) $d['qty']], $to);

        return siap($a->status === 'yes' ? __(':n moved to :place.', ['n' => $item->count((int) $d['qty']), 'place' => $to->name]) : __('Sent for approval. The items are reserved.'), $a->status === 'yes' ? null : route('approvals', ['turn' => 'open']));
    }

    // ---------- senarai barang ----------

    private function rules(?Item $i = null): array
    {
        return ['name' => ['required', 'string', 'max:80', Rule::unique('items')->where('team_id', auth()->user()->team_id)->ignore($i)], 'shelf' => ['required', Rule::in(array_keys(config('asetra.shelves')))], 'pic' => 'nullable|string|max:20', 'unit' => ['required', Rule::in(config('asetra.units'))],
            'price' => 'required|numeric|min:0|max:100000', 'min' => 'required|integer|min:0|max:100000', 'max' => 'required|integer|gte:min|max:100000'];
    }

    private static function clean(array $d): array
    {
        $pics = config("asetra.shelves.$d[shelf].1");

        return ['price' => sen($d['price']), 'pic' => in_array($d['pic'] ?? null, $pics, true) ? $d['pic'] : $pics[0]] + $d;
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules() + ['qty' => 'nullable|integer|min:0|max:100000', 'at' => 'nullable|integer']);
        $qty = (int) ($d['qty'] ?? 0);
        $at = $qty ? Location::where('stocked', true)->findOrFail($r->integer('at')) : null;
        unset($d['qty'], $d['at']);
        DB::transaction(function () use ($r, $d, $qty, $at) {
            $i = Item::create(self::clean($d) + ['supplier_id' => Supplier::from($r, 'stationery')]);
            $qty && StockDesk::receive($i, $at, $qty, kind: 'open');
        });

        return siap(__(':what added.', ['what' => $d['name']]), route('stationery', $at ? ['at' => $at->id] : []));
    }

    public function edit(Item $item)
    {
        return view('stock.edit', ['i' => $item]);
    }

    public function update(Request $r, Item $item)
    {
        $item->update(self::clean($r->validate($this->rules($item))) + ['active' => ! $r->boolean('hide'), 'supplier_id' => Supplier::from($r, 'stationery')]);

        return siap(__('Changes saved.'));
    }

    // ---------- senarai beli ----------

    public function buy(Request $r)
    {
        $places = $this->places($r->user())->filter(fn ($l) => $r->user()->keeps($l))->values();
        $at = $places->firstWhere('id', $r->integer('at'));

        return view('stock.buy', ['places' => $places, 'at' => $at, 'rows' => Stock::low()->whereIn('location_id', $at ? [$at->id] : $places->pluck('id'))->with(['item.supplier', 'location'])->get()->sortBy(fn ($s) => $s->location->name.'|'.$s->item->name)->groupBy('location_id')]);
    }

    /** Barang yang dah sampai masuk stok sekali gus. */
    public function bought(Request $r)
    {
        $d = $r->validate(['rows' => 'required|array|max:500', 'rows.*' => 'nullable|integer|min:0|max:100000', 'got' => 'required|array', 'got.*' => 'integer'], ['got.required' => __('Tick the items that arrived.')]);
        $n = 0;
        DB::transaction(function () use ($r, $d, &$n) {
            foreach (Stock::whereIn('id', $d['got'])->with(['item', 'location'])->get() as $s) {
                $q = (int) ($d['rows'][$s->id] ?? 0);
                if ($q > 0 && $r->user()->keeps($s->location)) {
                    StockDesk::receive($s->item, $s->location, $q, $s->item->supplier_id);
                    $n++;
                }
            }
        });

        return siap(trans_choice('{0} Nothing was added.|{1} 1 item added to stock.|[2,*] :n items added to stock.', $n, ['n' => $n]), route('stationery.buy'));
    }
}
