<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Pay;
use App\Models\PayLink;
use App\Models\User;
use App\Notifications\Letter;
use App\Support\Pay\Fact;
use App\Support\Pay\Gateway;
use App\Support\Pay\GatewayError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bayaran invois secara online. Invois hanya dikira dibayar selepas gateway sendiri mengesahkannya,
 * sama ada melalui tandatangan yang sah atau kerana kita bertanya terus. Pulangan pembayar bukan bukti.
 */
class PayDesk
{
    /** Akaun yang boleh digunakan pelanggan sekarang. */
    public static function live(): ?PayLink
    {
        $l = PayLink::active()->latest('id')->first();

        return $l?->open() ? $l : null;
    }

    public static function can(?Bill $b): bool
    {
        return $b && ! $b->paid_at && $b->amount > 0 && self::live();
    }

    // ---------- akaun gateway ----------

    /** Sambung akaun baru selepas kuncinya disemak. Akaun lama ditamatkan. */
    public static function connect(string $kind, array $d): PayLink
    {
        $l = new PayLink(['kind' => $kind, 'account' => trim($d['account'] ?? 'demo'), 'secret' => trim($d['secret'] ?? '') ?: null, 'sign' => trim($d['sign'] ?? '') ?: null, 'test' => (bool) ($d['test'] ?? false), 'hook' => Str::lower(Str::random(40))]);
        Gateway::for($l)->check();
        DB::transaction(function () use ($l) {
            $old = PayLink::active()->lockForUpdate()->get();
            $l->save();
            $old->each(fn ($o) => $o->update(['ended_at' => now()]));
        });
        PayLink::whereNotNull('ended_at')->get()->each(fn ($o) => self::forget($o));

        return $l;
    }

    public static function disconnect(PayLink $l): void
    {
        $l->update(['ended_at' => now()]);
        $l->pays()->where('status', 'open')->with(['link', 'bill'])->take(20)->get()->each(fn ($p) => self::drop($p));
        self::forget($l);
    }

    /** Kunci akaun lama dibuang sebaik tiada lagi bayaran yang perlu disemak dengannya. */
    private static function forget(PayLink $l): void
    {
        ($l->secret || $l->sign) && ! $l->pays()->where(fn ($q) => self::watched($q))->exists() && $l->update(['secret' => null, 'sign' => null]);
    }

    // ---------- bayar ----------

    /** Mula bayar satu invois. Invois kosong ialah bayaran percubaan RM2 oleh pemilik sistem. */
    public static function start(?Bill $b, User $u): Pay
    {
        $l = self::live() ?? Desk::no('pay', __('Online payment is not available right now.'));

        return Cache::lock('pay-'.($b?->id ?? 'try'), 60)->block(20, function () use ($b, $u, $l) {
            foreach ($b ? $b->pays()->where('status', 'open')->with(['link', 'bill.team'])->latest('id')->take(3)->get() : [] as $p) {
                // Mungkin dah dibayar tapi beritanya belum sampai.
                rescue(fn () => self::check($p), report: false);
                $p->refresh();
                if ($p->status === 'paid') {
                    break;
                }
                if ($p->url && ! $p->failed_at && $p->pay_link_id === $l->id && $p->amount === $b->amount && $p->created_at->gt(now()->subMinutes(30))) {
                    return $p;
                }
                self::drop($p, false);
            }
            $b?->refresh()->paid_at && Desk::no('pay', __('This invoice is already paid.'));
            $p = Pay::create(['pay_link_id' => $l->id, 'bill_id' => $b?->id, 'user_id' => $u->id, 'code' => str_replace('-', '', $b?->number ?? 'TRY').Str::upper(Str::random(9)), 'amount' => $b?->amount ?? 200]);
            $p->setRelation('link', $l)->setRelation('bill', $b?->load('team'))->setRelation('user', $u);
            try {
                $x = Gateway::for($l)->create($p);
                if ($x['test'] ?? false) {
                    // Kunci CHIP sendiri yang menentukan sama ada bayaran ini ujian.
                    $l->update(['test' => true]);
                    $l->open() || throw new GatewayError(__('These are test keys. Customers can only pay with live keys.'));
                }
                $p->update(['ref' => $x['ref'], 'url' => $x['url']]);
            } catch (GatewayError $e) {
                $p->update(['status' => 'closed']);
                self::broken($l, $e);
                Desk::no('pay', $u->operator ? $e->getMessage() : __('Online payment is not available right now. Try again later.'));
            }

            return $p;
        });
    }

    /** Alamat untuk pembayar: terus ke gateway, atau halaman kita yang menghantar borang. */
    public static function door(Pay $p): string
    {
        return $p->url ?? route('pay.go', $p->code);
    }

    // ---------- keputusan ----------

    /** Berita atau pulangan daripada gateway. */
    public static function news(PayLink $l, Request $r): ?Pay
    {
        $g = Gateway::for($l);
        $f = $g->news($r);
        $ref = $f?->ref ?: $g->refIn($r);
        $p = $ref ? $l->pays()->where(fn ($q) => $q->where('code', $ref)->orWhere('ref', $ref))->latest('id')->first() : null;
        if ($p) {
            // Tanpa tandatangan yang sah, berita itu hanya sebab untuk bertanya sendiri.
            $f ? self::settle($p, $f) : self::check($p);
        }

        return $p;
    }

    public static function check(Pay $p): Pay
    {
        if ($p->status === 'paid' || ! $p->ref || ($p->link->kind !== 'demo' && ! $p->link->secret)) {
            return $p;
        }
        $p->update(['checked_at' => now()]);
        try {
            self::settle($p, Gateway::for($p->link)->find($p));
        } catch (GatewayError $e) {
            self::broken($p->link, $e);
            throw $e;
        }

        return $p->refresh();
    }

    /** Selamat dipanggil berkali-kali. Gateway memang menghantar berita yang sama lebih daripada sekali. */
    public static function settle(Pay $pay, Fact $f): void
    {
        $new = DB::transaction(function () use ($pay, $f) {
            $p = Pay::whereKey($pay->id)->lockForUpdate()->with(['link', 'bill'])->firstOrFail();
            if ($p->status === 'paid') {
                return null;
            }
            if (! $f->paid) {
                $f->failed && $p->update(['failed_at' => now()]);
                $f->shut && $p->update(['status' => 'closed']);

                return null;
            }
            $b = $p->bill_id ? Bill::whereKey($p->bill_id)->lockForUpdate()->first() : null;
            $test = $f->test ?? $p->link->test;
            $bad = match (true) {
                $f->amount !== null && $f->amount !== $p->amount => 'amount',
                ! $b => null,
                $test && app()->isProduction() => 'test',
                (bool) $b->paid_at => 'twice',
                $b->amount !== $p->amount => 'amount',
                default => null,
            };
            $p->update(['status' => 'paid', 'paid_at' => $f->at ?? now(), 'failed_at' => null, 'method' => $f->method, 'problem' => $bad]);
            $b && ! $bad && Billing::paid($b);

            return $p;
        });
        $pay->refresh();
        if (! $new) {
            return;
        }
        if ($new->problem) {
            self::tell(['A payment needs your check: :no', ['no' => $new->code]], [[':amount came in for :no, but it could not be matched.', ['amount' => rm($new->amount), 'no' => $new->bill?->number ?? $new->code]]]);
        } elseif ($b = $new->bill?->fresh('team')) {
            Post::send(User::where('team_id', $b->team_id)->where('role', 'admin')->where('active', true)->get(), new Letter(['Payment received: :no', ['no' => $b->number]], [
                ['We received :amount for the :plan plan.', ['amount' => rm($b->amount), 'plan' => $b->plan]], ['Your plan is paid until :date.', ['date' => $b->to_on->format('d/m/Y')]],
            ], 'View invoice', route('billing.show', $b)));
        }
    }

    /** Tutup cubaan yang tak diperlukan lagi, supaya invois yang sama tak dibayar dua kali. */
    public static function drop(Pay $p, bool $ask = true): void
    {
        $ask && rescue(fn () => self::check($p), report: false);
        if ($p->refresh()->status !== 'open') {
            return;
        }
        $p->ref && $p->link->secret && rescue(fn () => Gateway::for($p->link)->close($p), report: false);
        $p->update(['status' => 'closed']);
    }

    public static function dropAll(Bill $b): void
    {
        $b->pays()->where('status', 'open')->with(['link', 'bill'])->get()->each(fn ($p) => self::drop($p));
    }

    /** Bayaran yang masih boleh berubah. Yang baru ditutup pun disemak, sebab tak semua gateway boleh membatalkannya. */
    public static function watched($q): void
    {
        $q->where(fn ($x) => $x->where('status', 'open')->where('created_at', '>', now()->subDays(3)))->orWhere(fn ($x) => $x->where('status', 'closed')->whereNotNull('ref')->where('created_at', '>', now()->subDay()));
    }

    /** Dijalankan setiap lima minit, sekiranya berita gateway tak sampai. */
    public static function sync(): int
    {
        $n = 0;
        $skip = [];
        $rows = Pay::where(fn ($q) => self::watched($q))->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(4)))->where('created_at', '<', now()->subMinutes(2))->with(['link', 'bill'])->orderBy('checked_at')->take(60)->get();
        foreach ($rows as $p) {
            // Semakan makin jarang apabila cubaan makin lama.
            if ($p->checked_at && $p->created_at->lt(now()->subHour()) && $p->checked_at->gt(now()->subMinutes(50))) {
                continue;
            }
            if (isset($skip[$p->pay_link_id])) {
                continue;
            }
            try {
                self::check($p);
            } catch (GatewayError $e) {
                // Gateway sibuk atau menolak kunci. Yang lain di situ dicuba pada pusingan seterusnya.
                $e->gone || $skip[$p->pay_link_id] = true;
            } catch (\Throwable $e) {
                report($e);
            }
            $n++;
        }
        Pay::where('status', 'open')->where('created_at', '<=', now()->subDays(3))->update(['status' => 'closed']);
        PayLink::whereNotNull('ended_at')->whereNotNull('secret')->get()->each(fn ($l) => self::forget($l));

        return $n;
    }

    private static function broken(PayLink $l, GatewayError $e): void
    {
        if ($e->dead && ! $l->broken_at && ! $l->ended_at) {
            $l->update(['broken_at' => now()]);
            self::tell(['Online payment has stopped', []], [[':g no longer accepts your keys. Customers cannot pay online until you connect it again.', ['g' => $l->name()]]]);
        }
    }

    private static function tell(array $subject, array $lines): void
    {
        Post::send(User::where('operator', true)->where('active', true)->get(), new Letter($subject, $lines, 'View invoices', route('owner.invoices')));
    }
}
