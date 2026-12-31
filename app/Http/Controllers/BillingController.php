<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Pay;
use App\Models\Plan;
use App\Support\Billing;
use App\Support\PayDesk;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function index(Request $r)
    {
        $t = $r->user()->team->load(['plan', 'nextPlan']);

        $bills = $t->bills()->latest('id')->take(24)->get();
        $open = $bills->firstWhere('paid_at', null);
        // Tanpa invois pun boleh bayar awal semasa percubaan atau selepas tamat. Invoisnya dibuat ketika itu.
        $pay = ! $t->free && PayDesk::live() && ($open ? $open->amount > 0 : in_array($t->state(), ['trial', 'late', 'ended'], true) && $t->price > 0);

        return view('settings.plan', ['t' => $t, 'pay' => $pay, 'end' => Billing::end($t), 'bills' => $bills, 'used' => ['staff' => $t->used('staff'), 'assets' => $t->used('assets'), 'locations' => $t->used('locations')]]);
    }

    public function plans(Request $r)
    {
        return view('settings.plans', ['t' => $r->user()->team, 'plans' => Plan::orderBy('sort')->get()]);
    }

    public function choose(Request $r)
    {
        $d = $r->validate(['plan' => 'required|integer|exists:plans,id', 'cycle' => 'required|in:month,year']);
        $t = $r->user()->team;
        abort_if($t->free, 404);
        $p = Plan::findOrFail($d['plan']);
        Billing::choose($t, $p, $d['cycle']);

        return siap($t->next_plan_id ? __('The :plan plan starts on :date.', ['plan' => $p->name, 'date' => tarikh($t->paid_until->copy()->addDay())]) : __('Plan changed to :plan.', ['plan' => $p->name]), route('billing'));
    }

    /** Bayaran online yang menjelaskan invois ini. */
    public static function via(Bill $b): ?Pay
    {
        return $b->paid_at ? $b->pays()->where('status', 'paid')->whereNull('problem')->with('link')->first() : null;
    }

    public function show(Request $r, Bill $bill)
    {
        abort_unless($bill->team_id === $r->user()->team_id, 404);

        $p = is_string($r->input('pay')) ? $bill->pays()->where('code', $r->input('pay'))->with(['link', 'bill'])->first() : null;
        // Bank kadang-kadang lambat mengesahkan, jadi kita tanya lagi setiap kali halaman ini disemak.
        if ($p?->status === 'open' && ! $p->failed_at && (! $p->checked_at || $p->checked_at->lt(now()->subSeconds(5)))) {
            rescue(fn () => PayDesk::check($p), report: false);
            $bill->refresh();
        }

        return view('invoice', ['b' => $bill->load('team'), 'owner' => false, 'p' => $p, 'via' => self::via($bill)]);
    }
}
