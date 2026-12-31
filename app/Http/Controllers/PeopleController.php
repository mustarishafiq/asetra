<?php

namespace App\Http\Controllers;

use App\Models\AssetEvent;
use App\Models\StockMove;
use App\Models\User;
use Illuminate\Http\Request;

class PeopleController extends Controller
{
    public function index(Request $r)
    {
        $late = fn ($q) => $q->late();

        return view('people.index', [
            'rows' => User::ours()->where('active', true)->seek(cari($r))->when($r->input('dept'), fn ($q, $d) => $q->where('department', is_string($d) ? $d : ''))
                ->when($r->input('has') === 'items', fn ($q) => $q->has('assets'))->when($r->input('has') === 'late', fn ($q) => $q->whereHas('assets', $late))->when($r->input('has') === 'none', fn ($q) => $q->doesntHave('assets'))
                ->with(['assets' => fn ($q) => $q->orderBy('due_on')])->withCount(['assets', 'assets as late_count' => $late])->orderByDesc('late_count')->orderByDesc('assets_count')->orderBy('name')->paginate(24)->withQueryString(),
            'depts' => self::depts(),
        ]);
    }

    public static function depts()
    {
        return User::ours()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department');
    }

    /** Orang boleh lihat profil sendiri. Profil orang lain hanya untuk admin. */
    public function show(Request $r, User $user)
    {
        abort_unless($r->user()->isAdmin() || $user->is($r->user()), 403);
        $all = $r->boolean('all');
        $log = AssetEvent::where('user_id', $user->id)->whereIn('kind', ['give', 'back'])->with('asset')->latest('id')->take(200)->get()->toBase()
            ->map(fn ($e) => ['at' => $e->created_at, 'art' => "i-{$e->asset->kind}", 'title' => $e->asset->name, 'sub' => $e->kind === 'give' ? __('Handed over') : __('Returned')])
            ->concat(StockMove::where('user_id', $user->id)->where('kind', 'take')->with('item')->latest('id')->take(200)->get()->toBase()->map(fn ($m) => ['at' => $m->created_at, 'art' => 'i-'.$m->item->pic, 'title' => $m->item->name, 'sub' => __('Took :n', ['n' => $m->item->count(-$m->qty)])]))
            ->sortByDesc('at')->values();

        return view('people.show', ['u' => $user->load(['location', 'licences']), 'assets' => $user->assets()->with('location')->orderByRaw('due_on is null')->orderBy('due_on')->get(), 'log' => $all ? $log : $log->take(6), 'more' => ! $all && $log->count() > 6, 'n' => $log->count()]);
    }

    /** Senarai pilihan orang untuk borang. Dicari di pelayan supaya sesuai untuk ribuan staf. */
    public function pick(Request $r)
    {
        abort_unless($r->user()->can('stock'), 403);
        $q = User::ours()->where('active', true)->seek(cari($r));
        $x = cari($r) === '' ? (clone $q)->orderByDesc(AssetEvent::selectRaw('max(id)')->whereColumn('user_id', 'users.id')) : $q;

        return view('people.pick', ['n' => $q->count(), 'rows' => $x->orderBy('name')->take(8)->get()]);
    }
}
