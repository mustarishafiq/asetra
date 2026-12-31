<?php

namespace App\Http\Controllers;

use App\Models\Ask;
use App\Models\Asset;
use App\Models\Licence;
use App\Models\Location;
use App\Models\Repair;
use App\Models\Stock;
use App\Support\Desk;
use App\Support\Menu;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $r)
    {
        $me = $r->user();

        return $me->isAdmin() ? $this->admin($me) : view('home-staff', [
            'me' => $me, 'assets' => $me->assets()->with('location')->orderByRaw('due_on is null')->orderBy('due_on')->get(), 'licences' => $me->licences()->orderBy('name')->get(),
            'asks' => Ask::where('user_id', $me->id)->with(['user', 'asset', 'licence', 'location', 'to', 'lines.item'])->latest('id')->take(5)->get(), 'turn' => Desk::mine($me)->count(),
        ]);
    }

    private function admin($me)
    {
        $n = Menu::counts($me);
        $late = Asset::late()->with('user')->orderBy('due_on')->take(5)->get();
        $soon = Licence::soon()->withCount('users')->orderBy('ends_on')->take(5)->get();
        $low = Stock::low()->with(['item', 'location'])->orderByRaw('qty - held')->take(3)->get();
        $new = Repair::where('status', 'new')->with('asset')->oldest()->take(3)->get();
        $urgent = collect()
            ->concat($soon->map(fn ($l) => ['rank' => hari($l->ends_on), 'art' => 'i-lesen', 'tint' => 'rose', 'title' => $l->name, 'sub' => trans_choice('{1} 1 user|[0,*] :n users', $l->users_count, ['n' => $l->users_count]), 'badge' => $l->badge(), 'url' => route('licences.show', $l)]))
            ->concat($late->map(fn ($a) => ['rank' => hari($a->due_on), 'art' => "i-$a->kind", 'tint' => 'blue', 'title' => $a->name, 'sub' => $a->user?->name, 'badge' => [$a->dueText(), 'red'], 'url' => route('assets.show', $a)]))
            ->concat($low->map(fn ($s) => ['rank' => $s->free() ? 6 : 0, 'art' => 'i-'.$s->item->pic, 'tint' => 'blue', 'title' => $s->item->name, 'sub' => $s->location->name, 'badge' => $s->free() ? [__('Low stock'), 'amber'] : [__('Out of stock'), 'red'], 'url' => route('stationery.show', [$s->item_id, 'at' => $s->location_id])]))
            ->concat($new->map(fn ($x) => ['rank' => 5, 'art' => 'i-'.$x->asset->kind, 'tint' => 'blue', 'title' => $x->asset->name, 'sub' => $x->problem, 'badge' => [__('Needs repair'), 'amber'], 'url' => route('repairs.show', $x)]))
            ->sortBy('rank')->take(6)->values();

        $all = Asset::alive()->get(['id', 'kind', 'price', 'bought_on', 'life', 'location_id']);
        $value = $all->groupBy(fn ($a) => $a->group())->map(fn ($g) => $g->sum(fn ($a) => $a->value()))->sortDesc();
        $places = Location::whereIn('id', $all->pluck('location_id')->unique())->get()->map(fn ($l) => ['l' => $l, 'n' => $all->where('location_id', $l->id)->count(), 'kinds' => $all->where('location_id', $l->id)->groupBy('kind')->sortByDesc->count()->keys()->take(3)])->sortByDesc('n')->take(6);
        // 12 bulan terakhir, supaya carta tak kosong setiap Januari.
        $from = today()->startOfMonth()->subMonths(11);
        $paid = Repair::where('status', 'done')->where('done_at', '>=', $from)->get(['cost', 'done_at'])->groupBy(fn ($x) => $x->done_at->format('Y-m'))->map->sum('cost');
        $costs = collect(range(0, 11))->map(fn ($i) => ['at' => $m = $from->copy()->addMonths($i), 'sum' => $paid[$m->format('Y-m')] ?? 0]);

        return view('home', compact('me', 'n', 'urgent', 'value', 'places', 'costs') + [
            'total' => $all->count(), 'locations' => Location::count(), 'loans' => Asset::where('status', 'used')->whereNotNull('due_on')->count(), 'licences' => Licence::count(), 'doing' => Repair::where('status', 'doing')->count(),
        ]);
    }

    /** Menu penuh untuk telefon dan tablet. */
    public function more(Request $r)
    {
        return view('more', ['menu' => Menu::of($r->user())]);
    }
}
