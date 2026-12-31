<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Bayarcash API v3. Rujukan: github.com/bayarcash/php-sdk */
class Bayarcash extends Gateway
{
    private const NEWS = ['record_type', 'transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number', 'currency', 'amount', 'payer_name', 'payer_email', 'payer_bank_name', 'status', 'status_description', 'datetime'];

    private const BACK = ['transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number', 'currency', 'amount', 'payer_bank_name', 'status', 'status_description'];

    protected function host(): string
    {
        return $this->link->test ? 'https://api.console.bayarcash-sandbox.com/v3' : 'https://api.console.bayar.cash/v3';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h->withToken($this->link->secret);
    }

    public function check(): void
    {
        $r = $this->call('get', '/portals?portal_key='.rawurlencode($this->link->account))->json();
        collect($r['data'] ?? $r)->contains(fn ($p) => is_array($p) && ($p['portal_key'] ?? null) === $this->link->account) || throw new GatewayError(__('Bayarcash has no portal with this key.'));
    }

    public function create(Pay $p): array
    {
        $d = array_filter(['portal_key' => $this->link->account, 'order_number' => $p->code, 'amount' => self::rm($p), 'payer_name' => self::who($p), 'payer_email' => self::email($p), 'return_url' => $this->link->back(), 'callback_url' => $this->hook()]);
        $d['checksum'] = $this->hash(['payment_channel', 'order_number', 'amount', 'payer_name', 'payer_email'], $d);
        $r = $this->call('post', '/payment-intents', $d)->json();
        $r = is_array($r['data'] ?? null) ? $r['data'] : $r;

        return ['ref' => self::text($r ?? [], 'id') ?: throw $this->strange(), 'url' => $this->page($r['url'] ?? null)];
    }

    /** Satu nombor boleh ada beberapa cubaan. Yang berjaya didahulukan. */
    public function find(Pay $p): Fact
    {
        $all = collect($this->call('get', '/transactions?order_number='.rawurlencode($p->code))->json('data') ?? [])->filter(fn ($t) => is_array($t) && self::text($t, 'order_number') === $p->code);
        $t = $all->first(fn ($t) => self::text($t, 'status') === '3') ?? $all->first(fn ($t) => in_array(self::text($t, 'status'), ['0', '1'], true)) ?? $all->first();

        return $t ? $this->fact($t) : new Fact($p->code);
    }

    public function close(Pay $p): void
    {
        $this->call('delete', '/payment-intents/'.rawurlencode($p->ref));
    }

    public function news(Request $r): ?Fact
    {
        $d = self::raw($r);
        $type = self::text($d, 'record_type');
        // Berita sebelum bayaran tak membawa keputusan, jadi ia tak dikira sebagai bukti.
        if ($type !== '' && $type !== 'transaction' || ! $this->link->sign) {
            return null;
        }

        return hash_equals($this->hash($type ? self::NEWS : self::BACK, $d), self::text($d, 'checksum')) ? $this->fact($d) : null;
    }

    public function refIn(Request $r): ?string
    {
        return self::text(self::raw($r), 'order_number') ?: null;
    }

    /** Nilai disusun ikut nama medan, dicantum dengan "|". */
    private function hash(array $fields, array $d): string
    {
        sort($fields);

        return hash_hmac('sha256', implode('|', array_map(fn ($k) => self::text($d, $k), $fields)), (string) $this->link->sign);
    }

    private function fact(array $d): Fact
    {
        $s = self::text($d, 'status');

        return new Fact(self::text($d, 'order_number'), paid: $s === '3', failed: in_array($s, ['2', '4', '5'], true), amount: in_array(self::text($d, 'currency'), ['', 'MYR'], true) ? Fact::sen($d['amount'] ?? null) : -1, at: Fact::time($d['datetime'] ?? null));
    }
}
