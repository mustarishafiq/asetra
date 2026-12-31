<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Support\Desk;
use App\Support\Sheet;
use App\Support\Spend;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    private function filter(Request $r)
    {
        $k = $r->input('kind');

        return Supplier::seek(cari($r))->when(is_string($k) && isset(config('asetra.supplies')[$k]), fn ($q) => $q->whereJsonContains('kinds', $k))->where('active', $r->input('show') !== 'off')->orderBy('name');
    }

    public function index(Request $r)
    {
        $paid = Spend::rows(today()->startOfMonth()->subMonths(11), today())->groupBy('s')->map->sum('v');

        return view('suppliers.index', ['rows' => $this->filter($r)->withCount(['assets', 'licences', 'repairs'])->paginate(24)->withQueryString(), 'paid' => $paid, 'any' => Supplier::exists()]);
    }

    public function export(Request $r)
    {
        $paid = Spend::rows(today()->startOfMonth()->subMonths(11), today())->groupBy('s')->map->sum('v');

        return Sheet::csv('suppliers', [__('Name'), __('Supplies'), __('Contact person'), __('Phone'), __('Email'), __('Address'), __('Devices'), __('Licences'), __('Repairs'), __('Paid in 12 months'), __('Note')],
            $this->filter($r)->withCount(['assets', 'licences', 'repairs'])->get()->map(fn ($s) => [$s->name, $s->does(), $s->person, $s->phone, $s->email, $s->address, $s->assets_count, $s->licences_count, $s->repairs_count, Sheet::rm($paid[$s->id] ?? 0), $s->note]));
    }

    /** Senarai untuk medan pembekal dalam borang. Yang biasa untuk jenis itu didahulukan. */
    public function pick(Request $r)
    {
        abort_unless($r->user()->can('stock'), 403);
        $q = cari($r);
        $k = is_string($r->input('kind')) ? $r->input('kind') : '';
        $rows = Supplier::where('active', true)->when($q !== '', fn ($x) => $x->whereRaw("name like ? escape '!'", [seperti($q)]))->orderBy('name')->get()->sortByDesc(fn ($s) => in_array($k, $s->kinds, true));

        return view('suppliers.pick', ['q' => $q, 'n' => $rows->count(), 'rows' => $rows->take(6), 'new' => $q !== '' && ! $rows->contains(fn ($s) => mb_strtolower($s->name) === mb_strtolower($q))]);
    }

    public function create()
    {
        return view('suppliers.form', ['s' => new Supplier(['kinds' => ['devices']])]);
    }

    private function data(Request $r, ?Supplier $s = null): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('suppliers')->where('team_id', $r->user()->team_id)->ignore($s)], 'kinds' => 'required|array', 'kinds.*' => Rule::in(array_keys(config('asetra.supplies'))),
            'person' => 'nullable|string|max:80', 'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() \-]{6,30}$/'], 'email' => 'nullable|email|max:190', 'address' => 'nullable|string|max:200', 'note' => 'nullable|string|max:500',
        ], ['kinds.required' => __('Choose at least one.')]);

        return ['kinds' => array_values(array_unique($d['kinds']))] + $d;
    }

    public function store(Request $r)
    {
        $s = Supplier::create($this->data($r));

        return siap(__(':what added.', ['what' => $s->name]), route('suppliers.show', $s));
    }

    public function show(Supplier $supplier)
    {
        $to = today();
        $from = today()->startOfMonth()->subMonths(11);
        $rows = Spend::rows($from, $to, null, $supplier->id);

        return view('suppliers.show', [
            's' => $supplier, 'months' => Spend::fill($from, $to, $rows), 'total' => $rows->sum('v'),
            'assets' => $supplier->assets()->with(['location', 'user'])->latest('bought_on')->latest('id')->take(6)->get(), 'assetsN' => $supplier->assets()->count(), 'worth' => (int) $supplier->assets()->sum('price'),
            'licences' => $supplier->licences()->orderByRaw('ends_on is null')->orderBy('ends_on')->take(6)->get(), 'licencesN' => $supplier->licences()->count(),
            'repairs' => $supplier->repairs()->with('asset')->latest('id')->take(6)->get(), 'repairsN' => $supplier->repairs()->count(),
            'moves' => $supplier->moves()->where('kind', 'receive')->with(['item', 'location'])->latest('id')->take(6)->get(), 'movesN' => $supplier->moves()->where('kind', 'receive')->count(),
        ]);
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.form', ['s' => $supplier, 'used' => $supplier->used()]);
    }

    public function update(Request $r, Supplier $supplier)
    {
        $supplier->update($this->data($r, $supplier) + ['active' => ! $r->boolean('hide')]);

        return siap(__('Changes saved.'));
    }

    public function destroy(Supplier $supplier)
    {
        $supplier->used() && Desk::no('name', __('This supplier has records. Hide it instead.'));
        $supplier->delete();

        return siap(__(':what deleted.', ['what' => $supplier->name]), route('suppliers'));
    }
}
