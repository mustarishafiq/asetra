<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** SecurePay Malaysia. Rujukan: docs.securepay.my. Pembayar dihantar dengan borang, bukan pautan. */
class Securepay extends Gateway
{
    protected function host(): string
    {
        return $this->link->test ? 'https://sandbox.securepay.my/api/v1' : 'https://securepay.my/api/v1';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h->withBasicAuth($this->link->account, $this->link->secret);
    }

    public function check(): void
    {
        // Menyemak ketiga-tiga kunci sekali gus.
        $this->call('post', '/merchants/validate', ['checksum_token' => $this->link->sign])->json('credential') === true || throw new GatewayError(__(':g did not accept these keys.', ['g' => 'SecurePay']), dead: true);
    }

    public function create(Pay $p): array
    {
        return ['ref' => $p->code, 'url' => null];
    }

    public function form(Pay $p): array
    {
        $back = $this->link->back();
        $d = ['buyer_email' => self::email($p), 'buyer_name' => self::who($p), 'buyer_phone' => (string) $p->user?->phone, 'callback_url' => $this->hook() ?? $back, 'order_number' => $p->code, 'product_description' => self::title($p), 'redirect_url' => $back, 'transaction_amount' => self::rm($p)];

        return [$this->host().'/payments', $d + ['checksum' => hash_hmac('sha256', implode('|', $d).'|'.$this->link->account, (string) $this->link->sign), 'token' => $this->link->secret, 'payment_source' => 'asetra']];
    }

    public function find(Pay $p): Fact
    {
        $r = $this->call('get', '/payments/status/'.rawurlencode($p->code))->json() ?? [];
        $all = array_is_list($r) ? $r : [is_array($r['data'] ?? null) ? $r['data'] : $r];
        $all = collect($all)->filter(fn ($x) => is_array($x) && self::text($x, 'order_number') === $p->code)->map(fn ($x) => $this->fact($x));

        return $all->first(fn ($f) => $f->paid) ?? $all->first() ?? new Fact($p->code);
    }

    /** Semua medan yang dihantar, disusun ikut nama. Senarainya bertambah dari semasa ke semasa, jadi ia tak ditetapkan di sini. */
    public function news(Request $r): ?Fact
    {
        $d = self::raw($r);
        $x = self::text($d, 'checksum');
        unset($d['checksum']);
        if ($x === '' || ! $this->link->sign || self::text($d, 'order_number') === '' || array_filter($d, 'is_array')) {
            return null;
        }
        ksort($d);

        return hash_equals(hash_hmac('sha256', implode('|', array_map(fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v, $d)), $this->link->sign), $x) ? $this->fact($d) : null;
    }

    public function refIn(Request $r): ?string
    {
        return self::text(self::raw($r), 'order_number') ?: null;
    }

    /** Kod 99 bermaksud akaun syarikat masih menunggu kelulusan kedua di bank. */
    private function fact(array $d): Fact
    {
        $s = $d['payment_status'] ?? $d['fpx_status'] ?? null;
        $yes = in_array($s, [true, 'true'], true);

        return new Fact(self::text($d, 'order_number'), paid: $yes, failed: in_array($s, [false, 'false'], true) && self::text($d, 'fpx_debit_auth_code') !== '99', amount: in_array(self::text($d, 'currency'), ['', 'MYR', 'RM'], true) ? Fact::sen($d['transaction_amount'] ?? $d['amount'] ?? null) : -1, method: isset($d['fpx_status']) ? 'fpx' : null);
    }
}
