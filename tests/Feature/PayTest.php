<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Pay;
use App\Models\PayLink;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\Letter;
use App\Support\Billing;
use App\Support\Pay\Billplz;
use App\Support\PayDesk;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Tandatangan dalam ujian ini dikira semula di sini, bukan dengan kod gateway kita sendiri. */
class PayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.url' => 'https://asetra.example.com']);
        url()->forceRootUrl('https://asetra.example.com');
    }

    private function link(string $kind, array $more = []): PayLink
    {
        return PayLink::create($more + ['kind' => $kind, 'account' => 'ACC', 'secret' => 'rahsia', 'sign' => 'tanda', 'hook' => str_repeat('a', 40)]);
    }

    /** @return array{0:User,1:Bill} pelanggan dengan satu invois RM249 */
    private function owing(): array
    {
        $u = $this->company();

        return [$u, Billing::bill($u->team)];
    }

    private function pay(PayLink $l, Bill $b, array $more = []): Pay
    {
        return Pay::create($more + ['pay_link_id' => $l->id, 'bill_id' => $b->id, 'user_id' => User::where('team_id', $b->team_id)->value('id'), 'code' => 'AS00001ABC', 'ref' => 'REF1', 'url' => 'https://bank.example.com/x', 'amount' => $b->amount]);
    }

    private static function mac(array $v, string $key): string
    {
        return hash_hmac('sha256', implode('|', $v), $key);
    }

    private function assertPaid(Bill $b): void
    {
        $b->refresh();
        $this->assertNotNull($b->paid_at);
        $this->assertSame($b->to_on->toDateString(), $b->team->fresh()->paid_until->toDateString());
        $this->assertSame('active', $b->team->fresh()->state());
    }

    // ---------- berita setiap gateway ----------

    public function test_billplz_news_with_a_true_signature_pays_the_invoice_once(): void
    {
        [$u, $b] = $this->owing();
        $l = $this->link('billplz');
        $this->pay($l, $b);
        $d = ['id' => 'REF1', 'collection_id' => 'ACC', 'paid' => 'true', 'state' => 'paid', 'amount' => '24900', 'paid_amount' => '24900', 'email' => 'a@example.com', 'name' => 'Satu ', 'mobile' => '', 'paid_at' => '2027-01-01 10:00:00 +0800'];
        // Contoh susunan seperti dalam dokumentasi mereka: ikut abjad, garis bawah sebelum huruf.
        $d['x_signature'] = self::mac(['amount24900', 'collection_idACC', 'emaila@example.com', 'idREF1', 'mobile', 'nameSatu ', 'paid_amount24900', 'paid_at2027-01-01 10:00:00 +0800', 'paidtrue', 'statepaid'], 'tanda');
        $this->raw($l->news(), http_build_query($d))->assertOk();
        $this->assertPaid($b);
        $until = $b->team->fresh()->paid_until;
        $this->raw($l->news(), http_build_query($d))->assertOk();
        $this->assertTrue($until->equalTo($b->team->fresh()->paid_until));
        Notification::assertSentToTimes($u, Letter::class, 1);
        // Pulangan pembayar guna bentuk billplz[...]
        $this->assertSame('billplzid1|billplzpaidtrue', Billplz::source(['paid' => 'true', 'id' => '1'], 'billplz'));
    }

    public function test_chip_news_is_checked_with_their_public_key(): void
    {
        [, $b] = $this->owing();
        $k = openssl_pkey_new(['private_key_bits' => 2048]);
        $l = $this->link('chip', ['sign' => openssl_pkey_get_details($k)['key']]);
        $this->pay($l, $b);
        $body = json_encode(['id' => 'REF1', 'status' => 'paid', 'is_test' => false, 'purchase' => ['total' => 24900, 'currency' => 'MYR'], 'transaction_data' => ['payment_method' => 'fpx']]);
        openssl_sign($body, $x, $k, OPENSSL_ALGO_SHA256);
        $this->raw($l->news(), $body, ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => base64_encode($x)])->assertOk();
        $this->assertPaid($b);
        $this->assertSame('fpx', Pay::first()->method);
    }

    public function test_bayarcash_news_and_return(): void
    {
        [, $b] = $this->owing();
        $l = $this->link('bayarcash');
        $p = $this->pay($l, $b);
        $d = ['record_type' => 'transaction', 'transaction_id' => 'trx_1', 'exchange_reference_number' => '1-2', 'exchange_transaction_id' => '99', 'order_number' => $p->code, 'currency' => 'MYR', 'amount' => '249.00', 'payer_name' => 'Satu', 'payer_email' => 'a@example.com', 'payer_bank_name' => 'Bank A', 'status' => '3', 'status_description' => 'Approved', 'datetime' => '2027-01-01 10:00:00'];
        $s = $d;
        ksort($s);
        $this->raw($l->news(), http_build_query($d + ['checksum' => self::mac($s, 'tanda')]))->assertOk();
        $this->assertPaid($b);

        $back = ['transaction_id' => 'trx_1', 'exchange_reference_number' => '1-2', 'exchange_transaction_id' => '99', 'order_number' => $p->code, 'currency' => 'MYR', 'amount' => '249.00', 'payer_bank_name' => 'Bank A', 'status' => '3', 'status_description' => 'Approved'];
        ksort($back);
        $this->get($l->back().'?'.http_build_query($back + ['checksum' => self::mac($back, 'tanda')]))->assertStatus(303)->assertRedirect(route('billing.show', [$b, 'pay' => $p->code]));
    }

    public function test_senangpay_news_in_both_hash_types(): void
    {
        foreach (['sha256', 'md5'] as $algo) {
            [, $b] = [null, Billing::bill($this->company($algo)->team)];
            $l = $this->link('senangpay', ['algo' => $algo, 'sign' => null, 'hook' => str_repeat($algo[0], 40)]);
            $p = $this->pay($l, $b, ['code' => 'AS'.strtoupper($algo), 'ref' => 'AS'.strtoupper($algo)]);
            $src = 'rahsia'.'1'.$p->code.'T1'.'Payment_was_successful';
            $h = $algo === 'md5' ? md5($src) : hash_hmac('sha256', $src, 'rahsia');
            $this->raw($l->news(), http_build_query(['status_id' => '1', 'order_id' => $p->code, 'transaction_id' => 'T1', 'msg' => 'Payment_was_successful', 'hash' => $h]))->assertOk()->assertSee('OK');
            $this->assertPaid($b);
        }
    }

    public function test_securepay_news_covers_every_field(): void
    {
        [, $b] = $this->owing();
        $l = $this->link('securepay');
        $p = $this->pay($l, $b, ['url' => null]);
        $d = ['order_number' => $p->code, 'payment_status' => 'true', 'transaction_amount' => '249.00', 'currency' => 'MYR', 'merchant_reference_number' => 'M1', 'buyer_name' => 'Satu', 'field_baru' => 'x'];
        $s = $d;
        ksort($s);
        $this->raw($l->news(), http_build_query($d + ['checksum' => self::mac($s, 'tanda')]))->assertOk();
        $this->assertPaid($b);
    }

    // ---------- berita palsu ----------

    public function test_false_news_makes_us_ask_the_gateway_and_never_pays_by_itself(): void
    {
        [, $b] = $this->owing();
        $l = $this->link('bayarcash');
        $p = $this->pay($l, $b);
        Http::fake(['*' => Http::response(['data' => []])]);
        $this->raw($l->news(), http_build_query(['record_type' => 'transaction', 'order_number' => $p->code, 'amount' => '249.00', 'status' => '3', 'checksum' => 'palsu']))->assertOk();
        $this->assertNull($b->fresh()->paid_at);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'transactions?order_number='.$p->code) && $r->hasHeader('Authorization', 'Bearer rahsia'));
        $this->post('https://asetra.example.com/webhooks/pay/'.str_repeat('b', 40))->assertNotFound();
        // Tandatangan kosong pun tak diterima bila kunci belum diisi.
        $l->update(['sign' => null]);
        $this->raw($l->news(), http_build_query(['order_number' => $p->code, 'status' => '3', 'amount' => '249.00', 'checksum' => hash_hmac('sha256', '', '')]));
        $this->assertNull($b->fresh()->paid_at);
    }

    public function test_wrong_amount_and_second_payment_are_kept_for_the_owner_to_check(): void
    {
        $op = $this->company('Pemilik');
        $op->forceFill(['operator' => true])->save();
        [$u, $b] = $this->owing();
        $l = $this->link('bayarcash');
        $a = $this->pay($l, $b);
        $two = $this->pay($l, $b, ['code' => 'AS00001DEF', 'ref' => 'REF2']);
        $row = fn ($p, $rm) => ['order_number' => $p->code, 'status' => 3, 'amount' => $rm, 'currency' => 'MYR'];
        Http::fakeSequence()->push(['data' => [$row($a, 1.00)]])->push(['data' => [$row($two, 249)]]);
        PayDesk::check($a);
        $this->assertNull($b->fresh()->paid_at);
        $this->assertSame('amount', $a->fresh()->problem);
        PayDesk::check($two);
        $this->assertPaid($b);
        $this->assertNull($two->fresh()->problem);
        Notification::assertSentTo($op, Letter::class);
        $a->update(['status' => 'paid', 'problem' => 'twice']);
        $this->actingAs($op)->get("owner/payments/$a->id")->assertOk()->assertDontSee('value="apply"', false);
        $this->post("owner/payments/$a->id", ['do' => 'back'])->assertSessionHasNoErrors();
        $this->assertNotNull($a->fresh()->solved_at);
        $this->actingAs($u)->get("owner/payments/$a->id")->assertForbidden();
    }

    public function test_paying_twice_is_flagged_not_extended(): void
    {
        [, $b] = $this->owing();
        $l = $this->link('senangpay', ['algo' => 'md5', 'sign' => null]);
        $a = $this->pay($l, $b, ['code' => 'A1', 'ref' => 'A1']);
        $c = $this->pay($l, $b, ['code' => 'A2', 'ref' => 'A2', 'status' => 'closed']);
        foreach ([$a, $c] as $p) {
            $this->raw($l->news(), http_build_query(['status_id' => '1', 'order_id' => $p->code, 'transaction_id' => 'T', 'msg' => 'm', 'hash' => md5("rahsia1{$p->code}Tm")]));
        }
        $this->assertPaid($b);
        $this->assertNull($a->fresh()->problem);
        $this->assertSame('twice', $c->fresh()->problem);
    }

    // ---------- mula bayar ----------

    public function test_customer_goes_to_the_gateway_and_a_new_click_uses_the_same_link(): void
    {
        [$u, $b] = $this->owing();
        $this->link('bayarcash');
        Http::fake(['*/payment-intents' => Http::response(['id' => 'pi_1', 'url' => 'https://bank.example.com/pi_1', 'status' => 'new']), '*/transactions*' => Http::response(['data' => []])]);
        $this->actingAs($u)->postJson("billing/$b->id/pay")->assertOk()->assertJson(['go' => 'https://bank.example.com/pi_1']);
        $this->postJson("billing/$b->id/pay")->assertJson(['go' => 'https://bank.example.com/pi_1']);
        $this->assertSame(1, Pay::count());
        Http::assertSent(function (Request $r) use ($u) {
            if (! str_ends_with($r->url(), '/payment-intents')) {
                return false;
            }
            $d = $r->data();

            return $d['amount'] === '249.00' && $d['checksum'] === self::mac([$d['amount'], $d['order_number'], $u->email, 'Satu', ''], 'tanda') && str_starts_with($d['callback_url'], 'https://asetra.example.com/webhooks/pay/');
        });
    }

    public function test_senangpay_link_and_securepay_form_carry_the_right_signature(): void
    {
        [$u, $b] = $this->owing();
        $l = $this->link('senangpay', ['algo' => 'sha256', 'sign' => null]);
        Http::fake(['*' => Http::response(['status' => 0, 'data' => []])]);
        $go = $this->actingAs($u)->postJson("billing/$b->id/pay")->json('go');
        parse_str(parse_url($go, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://app.senangpay.my/payment/ACC?', $go);
        $this->assertSame(hash_hmac('sha256', 'rahsia'.$q['detail'].'249.00'.$q['order_id'], 'rahsia'), $q['hash']);

        $l->update(['ended_at' => now()]);
        $s = $this->link('securepay', ['hook' => str_repeat('c', 40)]);
        $go = $this->postJson("billing/$b->id/pay")->json('go');
        $r = $this->get($go)->assertOk()->assertSee('action="https://securepay.my/api/v1/payments"', false);
        $this->assertStringContainsString("form-action 'self' https:;", $r->headers->get('Content-Security-Policy'));
        $p = Pay::where('pay_link_id', $s->id)->first();
        $this->assertStringContainsString(self::mac([$u->email, 'Satu', '', $s->news(), $p->code, 'Asetra '.$b->number, $s->back(), '249.00', 'ACC'], 'tanda'), $r->getContent());
        $this->assertStringContainsString("form-action 'self';", $this->get('billing')->headers->get('Content-Security-Policy'));
        $other = $this->company('Dua');
        $this->actingAs($other)->get($go)->assertNotFound();
        $this->post("billing/$b->id/pay")->assertNotFound();
    }

    public function test_trial_company_can_pay_early_and_staff_cannot_pay(): void
    {
        $u = $this->company();
        $this->link('demo', ['secret' => null, 'sign' => null]);
        $this->actingAs($u)->get('billing')->assertSee('Pay now');
        $go = $this->postJson('billing/pay')->json('go');
        $b = Bill::first();
        $this->post($go, ['ok' => 0])->assertRedirect(route('billing.show', [$b, 'pay' => Pay::first()->code]));
        $this->get(route('billing.show', [$b, 'pay' => Pay::first()->code]))->assertSee('did not go through');
        $go = $this->postJson("billing/$b->id/pay")->json('go');
        $this->post($go, ['ok' => 1]);
        $this->assertPaid($b);
        $this->assertTrue($b->fresh()->from_on->equalTo($u->team->fresh()->trial_ends_on->addDay()));
        $this->actingAs($this->person($u))->postJson('billing/pay')->assertForbidden();
    }

    public function test_changing_plan_closes_the_old_payment_link(): void
    {
        [$u, $b] = $this->owing();
        $p = $this->pay($this->link('bayarcash'), $b);
        Http::fake(['*transactions*' => Http::response(['data' => []]), '*payment-intents*' => Http::response([])]);
        $this->actingAs($u)->post('billing/plan', ['plan' => Plan::where('name', 'Starter')->value('id'), 'cycle' => 'month'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $p->fresh()->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/payment-intents/REF1'));
    }

    // ---------- akaun ----------

    public function test_keys_are_checked_kept_secret_and_dead_keys_hide_the_button(): void
    {
        [$u, $b] = $this->owing();
        $op = $this->company('Pemilik');
        $op->forceFill(['operator' => true])->save();
        Http::fake(['*portals*' => Http::sequence()->push([], 401)->push(['data' => [['portal_key' => 'PK']]]), '*' => Http::response([], 401)]);
        $d = ['kind' => 'bayarcash', 'account' => 'PK', 'secret' => 'tok', 'sign' => 'sum'];
        $this->actingAs($op)->post('owner/payments', $d)->assertSessionHasErrors('kind');
        $this->assertSame(0, PayLink::count());
        $this->post('owner/payments', $d)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('tok', (string) DB::table('pay_links')->value('secret'));
        $this->get('owner/payments')->assertOk()->assertDontSee('tok"', false);
        $this->actingAs($u)->get("billing/$b->id")->assertSee('Pay now');
        $this->post("billing/$b->id/pay")->assertSessionHasErrors('pay');
        $this->assertNotNull(PayLink::first()->broken_at);
        Notification::assertSentTo($op, Letter::class);
        $this->get("billing/$b->id")->assertDontSee('Pay now');
        $this->actingAs($op)->post('owner/payments/off');
        $this->assertNull(PayLink::first()->secret);
    }

    public function test_test_accounts_are_never_offered_in_production(): void
    {
        [, $b] = $this->owing();
        $l = $this->link('billplz', ['test' => true]);
        $this->assertTrue(PayDesk::can($b));
        $this->app['env'] = 'production';
        $this->assertFalse(PayDesk::can($b));
        $this->assertFalse((new PayLink(['kind' => 'demo']))->open());
        // Berita bayaran ujian pun tak melunaskan invois sebenar.
        $this->pay($l, $b);
        $d = ['id' => 'REF1', 'paid' => 'true', 'amount' => '24900'];
        $this->raw($l->news(), http_build_query($d + ['x_signature' => hash_hmac('sha256', 'amount24900|idREF1|paidtrue', 'tanda')]))->assertOk();
        $this->assertNull($b->fresh()->paid_at);
        $this->assertSame('test', Pay::first()->problem);
        $this->app['env'] = 'testing';
    }

    public function test_sync_finds_payments_whose_news_never_came(): void
    {
        [, $b] = $this->owing();
        $p = $this->pay($this->link('billplz'), $b);
        Http::fake(['*' => Http::response(['id' => 'REF1', 'paid' => true, 'state' => 'paid', 'amount' => 24900])]);
        $this->artisan('asetra:pay')->assertSuccessful();
        $this->assertNull($b->fresh()->paid_at);
        $this->travel(3)->minutes();
        $this->artisan('asetra:pay')->assertSuccessful();
        $this->assertPaid($b);
        $this->assertSame('paid', $p->fresh()->status);
    }

    /** Hantar isi mentah, sama seperti gateway. */
    private function raw(string $url, string $body, array $server = [])
    {
        return $this->call('POST', $url, [], [], [], $server + ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], $body);
    }
}
