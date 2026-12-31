<?php

namespace App\Http\Controllers;

use App\Models\Licence;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Desk;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LicenceController extends Controller
{
    public function index(Request $r)
    {
        $all = Licence::whereNotNull('ends_on')->orderBy('ends_on')->get(['id', 'name', 'cost', 'ends_on']);
        $months = collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->addMonths($i))->map(fn ($m) => ['at' => $m, 'rows' => $x = $all->filter(fn ($l) => $l->ends_on->isSameMonth($m))->values(), 'cost' => $x->sum('cost')]);

        return view('licences.index', ['months' => $months, 'expired' => $all->filter(fn ($l) => $l->ends_on->lt(today()))->count(), 'year' => Licence::sum('cost'), 'seats' => Licence::sum('seats'), 'used' => DB::table('licence_user')->whereIn('licence_id', Licence::select('id'))->count(),
            'rows' => $this->filter($r)->with(['users' => fn ($u) => $u->orderBy('licence_user.id')->limit(4)])->withCount(['users', 'asks as waiting' => fn ($a) => $a->where('status', 'wait')])->paginate(20)->withQueryString()]);
    }

    private function filter(Request $r)
    {
        $q = cari($r);

        return Licence::when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [seperti($q)])->orWhereRaw("licences.use like ? escape '!'", [seperti($q)])))
            ->when(is_string($r->input('month')) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $r->input('month')), fn ($x) => $x->whereDate('ends_on', '>=', $r->input('month').'-01')->whereDate('ends_on', '<', Carbon::parse($r->input('month').'-01')->addMonth()))
            ->when($r->input('when') === 'soon', fn ($x) => $x->soon())->when($r->input('when') === 'full', fn ($x) => $x->whereRaw('seats <= (select count(*) from licence_user where licence_id = licences.id)'))->when($r->input('when') === 'spare', fn ($x) => $x->whereRaw('seats > (select count(*) from licence_user where licence_id = licences.id)'))
            ->orderByRaw('ends_on is null')->orderBy('ends_on');
    }

    public function exporting()
    {
        return view('licences.export');
    }

    /** Kunci lesen tidak pernah dieksport. Hanya ditanda sama ada ia ada disimpan. */
    public function export(Request $r)
    {
        $date = fn ($d) => $d?->toDateString();
        if ($r->input('what') === 'seats') {
            return Sheet::csv('licence-seats', [__('Licence'), __('Name'), __('Staff no.'), __('Department'), __('Given on'), __('Expires on')], (function () use ($r, $date) {
                foreach ($this->filter($r)->with(['users' => fn ($u) => $u->orderBy('name')])->get() as $l) {
                    foreach ($l->users as $u) {
                        yield [$l->name, $u->name, $u->staff_no, $u->department ? __($u->department) : null, $date($u->pivot->created_at), $date($l->ends_on)];
                    }
                }
            })());
        }

        return Sheet::csv('licences', [__('Name'), __('Used for'), __('Supplier'), __('Seats'), __('Seats used'), __('Free seats'), __('Yearly cost'), __('Cost per seat'), __('Expires on'), __('Status'), __('Key saved')],
            $this->filter($r)->with('supplier')->withCount('users')->get()->map(fn ($l) => [$l->name, $l->use ? __($l->use) : null, $l->supplier?->name, $l->seats, $l->users_count, max(0, $l->seats - $l->users_count), Sheet::rm($l->cost), Sheet::rm((int) round($l->cost / max(1, $l->seats))), $date($l->ends_on), $l->badge()[0], $l->key ? __('Yes') : __('No')]));
    }

    private function data(Request $r, bool $new): array
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'use' => 'nullable|string|max:60', 'key' => 'nullable|string|max:500', 'seats' => 'required|integer|min:1|max:100000', 'cost' => 'required|numeric|min:0|max:10000000', 'ends_on' => 'nullable|date']);
        $d['cost'] = sen($d['cost']);
        $d['ends_on'] ??= null;
        $d['supplier_id'] = Supplier::from($r, 'licences');
        if (! $new && empty($d['key'])) {
            // Kosong bermaksud kekalkan kunci lama.
            unset($d['key']);
        }

        return $d;
    }

    public function store(Request $r)
    {
        $l = Licence::create($this->data($r, true));
        $l->log('add');

        return siap(__(':what added.', ['what' => $l->name]), route('licences'));
    }

    public function show(Request $r, Licence $licence)
    {
        $q = cari($r);

        return view('licences.show', ['l' => $licence->load('supplier')->loadCount(['users', 'asks as waiting' => fn ($a) => $a->where('status', 'wait')]), 'users' => $licence->users()->seek($q)->orderBy('name')->take(100)->get(), 'views' => $licence->events()->where('kind', 'view')->with('by')->latest('id')->take(5)->get(), 'steps' => Desk::steps('licence', (int) round($licence->cost / max(1, $licence->seats)))]);
    }

    public function edit(Licence $licence)
    {
        return view('licences.edit', ['l' => $licence]);
    }

    public function update(Request $r, Licence $licence)
    {
        $d = $this->data($r, false);
        DB::transaction(function () use ($licence, $d) {
            $l = Licence::whereKey($licence->id)->lockForUpdate()->first();
            $n = $l->users()->count() + $l->asks()->where('status', 'wait')->count();
            $d['seats'] < $n && Desk::no('seats', __(':n seats are in use. Free some seats first.', ['n' => $n]));
            $l->update($d);
            $l->log('edit');
        });

        return siap(__('Changes saved.'));
    }

    /** Kunci hanya dihantar apabila diminta, dan setiap kali dilihat direkodkan. */
    public function key(Licence $licence)
    {
        $licence->key || abort(404);
        $licence->log('view');

        return response()->json(['key' => $licence->key])->header('Cache-Control', 'no-store');
    }

    public function free(Licence $licence, User $user)
    {
        $licence->users()->detach($user->id) && $licence->log('back', $user);

        return siap(__('Seat freed.'));
    }

    public function renewing(Licence $licence)
    {
        return view('licences.renew', ['l' => $licence]);
    }

    public function renew(Request $r, Licence $licence)
    {
        $d = $r->validate(['ends_on' => 'required|date|after:today', 'cost' => 'required|numeric|min:0|max:10000000']);
        $licence->update(['ends_on' => $d['ends_on'], 'cost' => sen($d['cost'])]);
        $licence->log('renew');

        return siap(__('Renewed until :date.', ['date' => tarikh($licence->ends_on)]));
    }

    public function destroy(Licence $licence)
    {
        $licence->users()->exists() && Desk::no('licence', __('Free all seats before deleting this licence.'));
        $licence->asks()->where('status', 'wait')->exists() && Desk::no('licence', __('A request for this licence is waiting. Decide it first.'));
        $licence->delete();

        return siap(__(':what deleted.', ['what' => $licence->name]), route('licences'));
    }
}
