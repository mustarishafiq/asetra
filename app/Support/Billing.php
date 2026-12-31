<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Plan;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Letter;
use Illuminate\Support\Facades\DB;

/** Langganan syarikat. Bayaran disahkan oleh pemilik sistem apabila duit diterima. */
class Billing
{
    /** Hari terakhir yang dah dibayar atau percuma. */
    public static function end(Team $t)
    {
        return collect([$t->paid_until, $t->trial_ends_on])->filter()->max();
    }

    /** Invois untuk tempoh seterusnya. Dipanggil banyak kali pun hanya satu invois dibuat. */
    public static function bill(Team $team): ?Bill
    {
        return DB::transaction(function () use ($team) {
            $t = Team::whereKey($team->id)->lockForUpdate()->with(['plan', 'nextPlan'])->first();
            if ($t->free || ! $t->plan) {
                return null;
            }
            if ($b = $t->bills()->whereNull('paid_at')->latest('id')->first()) {
                return $b;
            }
            $end = self::end($t);
            $from = $end?->gte(today()) ? $end->copy()->addDay() : today();
            $p = $t->nextPlan ?? $t->plan;
            $cycle = $t->next_cycle ?? $t->cycle;

            return $t->bills()->create([
                'number' => sprintf('AS-%05d', (Bill::max('id') ?? 0) + 1), 'plan_id' => $p->id, 'plan' => $p->name, 'cycle' => $cycle, 'amount' => $t->nextPlan ? $p->price($cycle) : ($t->price ?: $p->price($cycle)),
                'from_on' => $from, 'to_on' => self::until($from, $cycle), 'due_on' => $from,
            ]);
        });
    }

    private static function until($from, string $cycle)
    {
        return ($cycle === 'year' ? $from->copy()->addYearNoOverflow() : $from->copy()->addMonthNoOverflow())->subDay();
    }

    public static function choose(Team $team, Plan $p, string $cycle): void
    {
        DB::transaction(function () use ($team, $p, $cycle) {
            $t = Team::whereKey($team->id)->lockForUpdate()->first();
            foreach (['staff' => __('staff'), 'assets' => __('assets'), 'locations' => __('locations')] as $k => $label) {
                $p->$k !== null && $t->used($k) > $p->$k && Desk::no('plan', __('You have :n :what. This plan allows :max.', ['n' => number_format($t->used($k)), 'what' => $label, 'max' => number_format($p->$k)]));
            }
            $new = ['plan_id' => $p->id, 'cycle' => $cycle, 'price' => $p->price($cycle), 'next_plan_id' => null, 'next_cycle' => null];
            if ($t->paid_until?->gte(today())) {
                $same = $t->plan_id === $p->id && $t->cycle === $cycle;
                $new = ['next_plan_id' => $same ? null : $p->id, 'next_cycle' => $same ? null : $cycle];
            }
            $t->update($new);
            // Invois yang belum dibayar ikut pilihan terbaru.
            if ($b = $t->bills()->whereNull('paid_at')->latest('id')->first()) {
                $b->update(['plan_id' => $p->id, 'plan' => $p->name, 'cycle' => $cycle, 'amount' => $new['price'] ?? ($t->next_plan_id ? $p->price($cycle) : $t->price), 'to_on' => self::until($b->from_on, $cycle)]);
            }
        });
        $team->refresh();
        // Pautan bayaran lama masih menyebut harga lama.
        $team->bills()->whereNull('paid_at')->get()->each(fn ($b) => PayDesk::dropAll($b));
        $team->locked() && self::bill($team);
    }

    public static function paid(Bill $bill): void
    {
        DB::transaction(function () use ($bill) {
            $b = Bill::whereKey($bill->id)->lockForUpdate()->with('team')->firstOrFail();
            $b->paid_at && Desk::no('bill', __('This invoice is already paid.'));
            // Bayaran lewat selepas akaun ditutup: tempoh baru bermula hari ini.
            $from = $b->from_on->copy()->addDays(config('asetra.grace_days'))->lt(today()) ? today() : $b->from_on;
            $b->update(['paid_at' => now(), 'from_on' => $from, 'to_on' => self::until($from, $b->cycle)]);
            $b->team->update(['paid_until' => $b->to_on, 'plan_id' => $b->plan_id ?? $b->team->plan_id, 'cycle' => $b->cycle, 'price' => $b->amount, 'next_plan_id' => null, 'next_cycle' => null]);
        });
    }

    public static function remind(Bill $b): void
    {
        $b->update(['nudged_at' => now()]);
        Post::send(User::where('team_id', $b->team_id)->where('role', 'admin')->where('active', true)->get(), new Letter(['Invoice :no from :app', ['no' => $b->number, 'app' => config('app.name')]], array_filter([
            ['The :plan plan for :team is :amount, due on :date.', ['plan' => $b->plan, 'team' => $b->team->name, 'amount' => rm($b->amount), 'date' => $b->due_on->format('d/m/Y')]], config('asetra.pay_to') ? ['Pay to: :how', ['how' => config('asetra.pay_to')]] : null,
            PayDesk::can($b) ? ['You can pay online from the invoice page.', []] : null,
        ]), 'View invoice', route('billing.show', $b)));
    }
}
