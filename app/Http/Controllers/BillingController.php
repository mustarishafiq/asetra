<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Plan;
use App\Support\Billing;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function index(Request $r)
    {
        $t = $r->user()->team->load(['plan', 'nextPlan']);

        return view('settings.plan', ['t' => $t, 'end' => Billing::end($t), 'bills' => $t->bills()->latest('id')->take(24)->get(), 'used' => ['staff' => $t->used('staff'), 'assets' => $t->used('assets'), 'locations' => $t->used('locations')]]);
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

    public function show(Request $r, Bill $bill)
    {
        abort_unless($bill->team_id === $r->user()->team_id, 404);

        return view('invoice', ['b' => $bill->load('team'), 'owner' => false]);
    }
}
