<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Pay;
use App\Models\PayLink;
use App\Models\User;
use App\Support\Billing;
use App\Support\Pay\Fact;
use App\Support\Pay\Gateway;
use App\Support\Pay\GatewayError;
use App\Support\PayDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PayController extends Controller
{
    // ---------- pelanggan ----------

    /** Bayar invois ini, atau buat invois dahulu bila tempoh percubaan atau langganan dah tamat. */
    public function start(Request $r, ?Bill $bill = null)
    {
        $t = $r->user()->team;
        $b = $bill?->exists ? $bill : (in_array($t->state(), ['trial', 'late', 'ended'], true) ? Billing::bill($t) : $t->bills()->whereNull('paid_at')->latest('id')->first());
        abort_unless($b && $b->team_id === $t->id && $b->amount > 0, 404);

        return self::to(PayDesk::door(PayDesk::start($b, $r->user())));
    }

    private static function to(string $url)
    {
        return request()->expectsJson() ? response()->json(['go' => $url]) : redirect()->away($url);
    }

    private static function mine(Request $r, string $code): Pay
    {
        $p = Pay::where('code', $code)->with(['link', 'bill.team', 'user'])->firstOrFail();
        abort_unless($p->bill ? $p->bill->team_id === $r->user()->team_id && $r->user()->isAdmin() : $r->user()->can('operator'), 404);

        return $p;
    }

    /** Gateway yang hanya menerima borang. Halaman ini menghantarnya sebaik dibuka. */
    public function go(Request $r, string $code)
    {
        $p = self::mine($r, $code)->setRelation('user', $r->user());
        if ($r->isMethod('post')) {
            $r->merge(['phone' => User::phone($r->input('phone'))]);
            $r->user()->update($r->validate(['phone' => ['required', 'regex:'.User::PHONE]], ['phone.*' => __('Enter a phone number, like 012 345 6789.')]));

            return self::to(route('pay.go', $code));
        }
        if ($p->status !== 'open' || ! ($f = Gateway::for($p->link)->form($p))) {
            return redirect(self::home($p));
        }
        if (! $r->user()->phone) {
            return view('pay.phone', ['p' => $p]);
        }
        $r->attributes->set('form-action', "'self' https:");

        return response()->view('pay.go', ['p' => $p, 'to' => $f[0], 'f' => $f[1]])->header('Cache-Control', 'no-store');
    }

    public function demo(Request $r, string $code)
    {
        abort_if(app()->isProduction(), 404);
        $p = self::mine($r, $code);
        if ($p->link->kind !== 'demo' || $p->status !== 'open') {
            return redirect(self::home($p));
        }
        if ($r->isMethod('post')) {
            PayDesk::settle($p, $r->boolean('ok') ? new Fact($p->code, paid: true, amount: $p->amount, method: 'fpx') : new Fact($p->code, failed: true));

            return redirect(self::home($p));
        }

        return view('pay.demo', ['p' => $p]);
    }

    private static function home(?Pay $p): string
    {
        return match (true) {
            ! $p => route('billing'), (bool) $p->bill_id => route('billing.show', [$p->bill_id, 'pay' => $p->code]), default => route('owner.pay', ['pay' => $p->code]),
        };
    }

    // ---------- dari gateway, tanpa log masuk ----------

    private static function link(string $hook): PayLink
    {
        return PayLink::where('hook', $hook)->firstOrFail();
    }

    public function hook(Request $r, string $hook)
    {
        $l = self::link($hook);
        try {
            PayDesk::news($l, $r);
        } catch (GatewayError $e) {
            // Jawapan gagal membuat gateway menghantar semula kemudian.
            return response('Try again', 503)->header('Retry-After', '60');
        }

        return response('OK');
    }

    public function back(Request $r, string $hook)
    {
        $l = self::link($hook);
        $p = null;
        try {
            $p = PayDesk::news($l, $r);
        } catch (GatewayError) {
            // Belum dapat jawapan. Halaman invois akan menyemak lagi.
            $c = (string) (Gateway::for($l)->refIn($r) ?? '');
            $p = $l->pays()->where(fn ($q) => $q->where('code', $c)->orWhere('ref', $c))->first();
        }

        return redirect(self::home($p), 303);
    }

    // ---------- pemilik sistem ----------

    public function manage(Request $r)
    {
        $l = PayLink::active()->latest('id')->first();
        $p = is_string($r->input('pay')) ? Pay::whereNull('bill_id')->where('code', $r->input('pay'))->first() : null;

        return view('owner.pay', ['l' => $r->boolean('new') ? null : $l, 'has' => $l, 'p' => $p, 'n' => $l ? $l->pays()->where('status', 'paid')->whereNotNull('bill_id')->count() : 0, 'sum' => $l ? (int) $l->pays()->where('status', 'paid')->whereNotNull('bill_id')->sum('amount') : 0]);
    }

    public function connect(Request $r)
    {
        $all = array_keys(config('asetra.gateways'));
        app()->isProduction() || $all[] = 'demo';
        $k = $r->validate(['kind' => 'required|in:'.implode(',', $all)], ['kind.*' => __('Choose a payment gateway.')])['kind'];
        $d = [];
        if ($k !== 'demo') {
            $f = config("asetra.gateways.$k.fields");
            $d = $r->validate(array_map(fn ($l) => 'required|string|max:2000', $f), [], array_map(fn ($l) => __($l), $f)) + ['test' => $r->boolean('test')];
        }
        try {
            $l = PayDesk::connect($k, $d);
        } catch (GatewayError $e) {
            throw ValidationException::withMessages(['kind' => $e->getMessage()]);
        }

        return siap(__(':g is connected.', ['g' => $l->name()]), route('owner.pay'));
    }

    /** Saluran yang ditawarkan kepada pelanggan. Hanya yang dibuka di portal gateway boleh dipilih. */
    public function ways(Request $r)
    {
        $l = PayLink::active()->latest('id')->firstOrFail();
        abort_unless((bool) $l->ways, 404);
        $on = $r->validate(['ways' => 'required|array', 'ways.*' => 'integer|in:'.implode(',', array_keys($l->ways))], ['ways.*' => __('Keep at least one payment method on.')])['ways'];
        $l->update(['ways' => array_map(fn ($k) => in_array($k, array_map('intval', $on), true), array_combine($k = array_keys($l->ways), $k))]);

        return siap(__('Payment methods saved.'), route('owner.pay'));
    }

    public function disconnect()
    {
        PayDesk::disconnect($l = PayLink::active()->latest('id')->firstOrFail());

        return siap(__(':g is disconnected.', ['g' => $l->name()]), route('owner.invoices'));
    }

    public function try(Request $r)
    {
        return self::to(PayDesk::door(PayDesk::start(null, $r->user())));
    }

    public function trouble(Pay $pay)
    {
        abort_unless($pay->problem && ! $pay->solved_at, 404);

        return view('owner.trouble', ['p' => $pay->load(['link', 'bill.team'])]);
    }

    public function solve(Request $r, Pay $pay)
    {
        abort_unless($pay->problem && ! $pay->solved_at, 404);
        $pay->load('bill');
        $r->input('do') === 'apply' && $pay->bill && ! $pay->bill->paid_at && Billing::paid($pay->bill);
        $pay->update(['solved_at' => now()]);

        return siap(__('Payment sorted.'), route('owner.invoices'));
    }
}
