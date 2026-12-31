<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** CHIP Collect. Rujukan: docs.chip-in.asia */
class Chip extends Gateway
{
    protected function host(): string
    {
        return 'https://gate.chip-in.asia/api/v1';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h->withToken($this->link->secret);
    }

    public function check(): void
    {
        $this->call('get', '/payment_methods/', ['brand_id' => $this->link->account, 'currency' => 'MYR', 'amount' => 1000])->json('available_payment_methods') || throw new GatewayError(__('This CHIP brand has no payment method turned on yet.'));
        // Kunci untuk menyemak tandatangan berita. Jawapannya teks PEM dalam bentuk JSON.
        $key = json_decode($this->call('get', '/public_key/')->body(), true);
        is_string($key) && str_contains($key, 'PUBLIC KEY') || throw $this->strange();
        $this->link->sign = $key;
    }

    public function create(Pay $p): array
    {
        $back = $this->link->back().'?pay='.$p->code;
        $r = $this->call('post', '/purchases/', array_filter(['brand_id' => $this->link->account, 'reference' => $p->code, 'creator_agent' => 'Asetra', 'client' => ['email' => self::email($p), 'full_name' => self::who($p)],
            'purchase' => ['currency' => 'MYR', 'products' => [['name' => self::title($p), 'price' => $p->amount]]], 'success_callback' => $this->hook(), 'success_redirect' => $back, 'failure_redirect' => $back, 'cancel_redirect' => $back]))->json();
        if (! is_string($r['id'] ?? null) || ($r['purchase']['total'] ?? null) !== $p->amount) {
            throw $this->strange();
        }

        return ['ref' => $r['id'], 'url' => $this->page($r['checkout_url'] ?? null), 'test' => (bool) ($r['is_test'] ?? false)];
    }

    public function find(Pay $p): Fact
    {
        return $this->fact($this->call('get', '/purchases/'.rawurlencode($p->ref).'/')->json() ?? []);
    }

    public function close(Pay $p): void
    {
        $this->call('post', '/purchases/'.rawurlencode($p->ref).'/cancel/');
    }

    public function news(Request $r): ?Fact
    {
        $x = base64_decode((string) $r->header('X-Signature'), true);
        $key = $this->link->sign ? @openssl_pkey_get_public($this->link->sign) : false;

        return $x && $key && openssl_verify($r->getContent(), $x, $key, OPENSSL_ALGO_SHA256) === 1 ? $this->fact(json_decode($r->getContent(), true) ?? []) : null;
    }

    public function refIn(Request $r): ?string
    {
        $d = self::raw($r);

        return self::text($d, 'id') ?: (self::text($d, 'pay') ?: null);
    }

    private function fact(array $d): Fact
    {
        $s = $d['status'] ?? '';
        $m = $d['transaction_data']['payment_method'] ?? '';
        $m = is_string($m) ? $m : '';

        return new Fact(self::text($d, 'id'), paid: in_array($s, ['paid', 'cleared', 'settled'], true), shut: in_array($s, ['cancelled', 'expired'], true), failed: in_array($s, ['error', 'blocked'], true),
            // Mata wang lain tak pernah sepadan dengan jumlah invois.
            amount: ($d['purchase']['currency'] ?? 'MYR') === 'MYR' && is_int($d['purchase']['total'] ?? null) ? $d['purchase']['total'] : -1, test: isset($d['is_test']) ? (bool) $d['is_test'] : null,
            method: match (true) {
                $m === '' => null, str_starts_with($m, 'fpx') => 'fpx', in_array($m, ['visa', 'mastercard', 'maestro'], true) => 'card', str_contains($m, 'duitnow') => 'qr', default => 'other'
            },
            at: Fact::time($d['payment']['paid_on'] ?? null));
    }
}
