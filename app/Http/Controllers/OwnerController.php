<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Bill;
use App\Models\Pay;
use App\Models\PayLink;
use App\Models\Plan;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Letter;
use App\Support\Billing;
use App\Support\PayDesk;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Kawasan pemilik sistem. Nampak syarikat dan langganan, bukan data aset pelanggan. */
class OwnerController extends Controller
{
    private static function monthly(Team $t): int
    {
        return in_array($t->state(), ['active', 'late'], true) ? (int) round($t->cycle === 'year' ? $t->price / 12 : $t->price) : 0;
    }

    public function home()
    {
        $teams = Team::with('plan')->get();
        $paid = Bill::where('paid_at', '>=', now()->startOfMonth()->subMonths(11))->get(['amount', 'paid_at', 'plan_id']);
        $plans = Plan::orderBy('sort')->get();
        // Warna ikut pakej, bukan ikut kedudukan jualan. Susunan ini masih boleh dibezakan oleh orang buta warna.
        $lines = $plans->values()->mapWithKeys(fn ($p, $i) => [$p->id => [$p->name, ['c3', 'c1', 'c2'][$i] ?? 'c6']])->all() + ($paid->contains(fn ($b) => ! $plans->contains('id', $b->plan_id)) ? [0 => [__('Other'), 'c6']] : []);
        $late = Bill::whereNull('paid_at')->whereDate('due_on', '<', today());
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i))->map(fn ($m) => ['at' => $m, 'rows' => $paid->filter(fn ($b) => $b->paid_at->isSameMonth($m))])->map(fn ($m) => ['at' => $m['at'], 'sum' => $m['rows']->sum('amount'), 'by' => $m['rows']->groupBy(fn ($b) => isset($lines[$b->plan_id]) ? $b->plan_id : 0)->map->sum('amount')]);

        return view('owner.home', ['months' => $months, 'monthly' => $teams->sum(fn ($t) => self::monthly($t)), 'states' => $teams->countBy(fn ($t) => $t->state()), 'plans' => $plans, 'lines' => $lines, 'by' => $teams->filter(fn ($t) => self::monthly($t) > 0)->countBy('plan_id'), 'bySum' => $teams->groupBy('plan_id')->map(fn ($g) => $g->sum(fn ($t) => self::monthly($t))), 'teams' => $teams,
            'late' => (clone $late)->with('team')->orderBy('due_on')->take(5)->get(), 'lateSum' => (clone $late)->sum('amount'), 'lateN' => $late->count(),
            'trials' => $teams->filter(fn ($t) => $t->state() === 'trial')->sortBy('trial_ends_on')->take(5), 'staff' => User::where('active', true)->count(), 'assets' => Asset::withoutGlobalScope('team')->count()]);
    }

    public function customers(Request $r)
    {
        $q = cari($r);
        $rows = Team::with('plan')->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [seperti($q)])->orWhereHas('users', fn ($u) => $u->whereRaw("email like ? escape '!'", [seperti($q)]))))->when($r->integer('plan'), fn ($x, $p) => $x->where('plan_id', $p))->withCount(['users' => fn ($u) => $u->where('active', true)])->latest('id')->get();
        $s = is_string($r->input('state')) ? $r->input('state') : '';
        $rows = $s ? $rows->filter(fn ($t) => $t->state() === $s)->values() : $rows;
        $page = max(1, $r->integer('page', 1));

        return view('owner.customers', ['states' => Team::all()->countBy(fn ($t) => $t->state()), 'rows' => new LengthAwarePaginator($rows->forPage($page, 25), $rows->count(), 25, $page, ['path' => $r->url(), 'query' => $r->query()]), 'plans' => Plan::orderBy('sort')->get(), 'assets' => Asset::withoutGlobalScope('team')->where('status', '!=', 'retired')->selectRaw('team_id, count(*) n')->groupBy('team_id')->pluck('n', 'team_id')]);
    }

    public function create()
    {
        return view('owner.new', ['plans' => Plan::orderBy('sort')->get()]);
    }

    public function store(Request $r)
    {
        $r->merge(['email' => is_string($r->input('email')) ? Str::lower($r->input('email')) : null]);
        $d = $r->validate(['team' => 'required|string|max:80', 'name' => 'required|string|max:80', 'email' => 'required|email|max:190|unique:users', 'plan' => 'required|integer|exists:plans,id', 'cycle' => 'required|in:month,year']);
        $u = AuthController::open($d);
        $url = $u->newInvite();
        rescue(fn () => $u->load('team')->notify(new Letter(['You are invited to :team', ['team' => $u->team->name]], [['Set a password to see your devices and send requests.', []]], 'Set password', $url)));
        session()->flash('link', $url);

        return siap(__(':what added.', ['what' => $d['team']]), route('owner.customers'));
    }

    public function show(Team $team)
    {
        return view('owner.customer', ['t' => $team->load(['plan', 'nextPlan']), 'end' => Billing::end($team), 'admins' => $team->users()->where('role', 'admin')->where('active', true)->take(3)->get(), 'bills' => $team->bills()->latest('id')->take(6)->get(), 'plans' => Plan::orderBy('sort')->get(), 'used' => ['staff' => $team->used('staff'), 'assets' => $team->used('assets'), 'locations' => $team->used('locations')]]);
    }

    /** Pertukaran oleh pemilik sistem berkuat kuasa serta-merta. */
    public function plan(Request $r, Team $team)
    {
        $d = $r->validate(['plan' => 'required|integer|exists:plans,id', 'cycle' => 'required|in:month,year', 'price' => 'nullable|numeric|min:0|max:10000000']);
        $p = Plan::findOrFail($d['plan']);
        $price = isset($d['price']) ? sen($d['price']) : $p->price($d['cycle']);
        $team->update(['plan_id' => $p->id, 'cycle' => $d['cycle'], 'price' => $price, 'free' => $r->boolean('free'), 'next_plan_id' => null, 'next_cycle' => null]);

        return siap(__('Plan changed to :plan.', ['plan' => $p->name]));
    }

    public function extend(Request $r, Team $team)
    {
        $d = $r->validate(['days' => 'required|integer|min:1|max:365']);
        $from = $team->trial_ends_on?->gte(today()) ? $team->trial_ends_on : today();
        $team->update(['trial_ends_on' => $from->copy()->addDays((int) $d['days'])]);

        return siap(__('Trial extended to :date.', ['date' => tarikh($team->trial_ends_on)]));
    }

    public function block(Request $r, Team $team)
    {
        abort_if($team->id === $r->user()->team_id, 422, __('You cannot suspend your own company.'));
        $team->update(['blocked_at' => $team->blocked_at ? null : now()]);

        return siap($team->blocked_at ? __(':who is suspended.', ['who' => $team->name]) : __(':who can log in again.', ['who' => $team->name]));
    }

    public function plans()
    {
        $teams = Team::whereNull('blocked_at')->get();

        return view('owner.plans', ['plans' => Plan::orderBy('sort')->get(), 'n' => $teams->countBy('plan_id'), 'sum' => $teams->groupBy('plan_id')->map(fn ($g) => $g->sum(fn ($t) => self::monthly($t)))]);
    }

    public function editPlan(Plan $plan)
    {
        return view('owner.plan', ['p' => $plan]);
    }

    public function savePlan(Request $r, Plan $plan)
    {
        $d = $r->validate(['name' => 'required|string|max:60', 'about' => 'nullable|string|max:120', 'month' => 'required|numeric|min:0|max:1000000', 'year' => 'required|numeric|min:0|max:10000000', 'staff' => 'nullable|integer|min:1', 'assets' => 'nullable|integer|min:1', 'locations' => 'nullable|integer|min:1']);
        $plan->update(['month' => sen($d['month']), 'year' => sen($d['year']), 'staff' => $d['staff'] ?? null, 'assets' => $d['assets'] ?? null, 'locations' => $d['locations'] ?? null] + $d);

        return siap(__('Plan saved. Current customers keep their price.'));
    }

    public function invoices(Request $r)
    {
        $q = cari($r);
        $s = $r->input('state');
        $rows = Bill::with('team')->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereRaw("number like ? escape '!'", [seperti($q)])->orWhereHas('team', fn ($t) => $t->whereRaw("name like ? escape '!'", [seperti($q)]))))
            ->when(is_string($r->input('month')) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $r->input('month')), fn ($x) => $x->whereDate('due_on', '>=', $r->input('month').'-01')->whereDate('due_on', '<', Carbon::parse($r->input('month').'-01')->addMonth()))
            ->when($s === 'paid', fn ($x) => $x->whereNotNull('paid_at'))->when($s === 'late', fn ($x) => $x->whereNull('paid_at')->whereDate('due_on', '<', today()))->when($s === 'open', fn ($x) => $x->whereNull('paid_at')->whereDate('due_on', '>=', today()));
        $late = Bill::whereNull('paid_at')->whereDate('due_on', '<', today());
        $open = Bill::whereNull('paid_at')->whereDate('due_on', '>=', today());
        $paid = Bill::where('paid_at', '>=', now()->startOfMonth());
        $sum = fn ($x) => [(int) (clone $x)->sum('amount'), (clone $x)->count()];

        return view('owner.invoices', ['rows' => $rows->orderByRaw('paid_at is not null')->orderBy('due_on')->orderByDesc('id')->paginate(25)->withQueryString(), 'paid' => $sum($paid), 'late' => $sum($late), 'open' => $sum($open),
            'months' => collect(range(-1, 11))->mapWithKeys(fn ($i) => [($m = now()->startOfMonth()->subMonths($i))->format('Y-m') => $m->translatedFormat('F Y')]), 'link' => PayLink::active()->latest('id')->first(), 'bad' => Pay::trouble()->with(['bill.team', 'link'])->latest('id')->take(5)->get(), 'badN' => Pay::trouble()->count()]);
    }

    public function invoice(Bill $bill)
    {
        return view('invoice', ['b' => $bill->load('team'), 'owner' => true, 'p' => null, 'via' => BillingController::via($bill)]);
    }

    public function paid(Bill $bill)
    {
        Billing::paid($bill);
        PayDesk::dropAll($bill);

        return siap(__(':no marked as paid.', ['no' => $bill->number]));
    }

    public function nudge(Bill $bill)
    {
        abort_if((bool) $bill->paid_at, 404);
        Billing::remind($bill->load('team'));

        return siap(__('A reminder was sent to :who.', ['who' => $bill->team->name]));
    }
}
