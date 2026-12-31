<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Bayarcash API v3. Rujukan: api.webimpian.support/bayarcash dan github.com/bayarcash/php-sdk */
class Bayarcash extends Gateway
{
    private const NEWS = ['record_type', 'transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number', 'currency', 'amount', 'payer_name', 'payer_email', 'payer_bank_name', 'status', 'status_description', 'datetime'];

    private const BACK = ['transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number', 'currency', 'amount', 'payer_bank_name', 'status', 'status_description'];

    /** Saluran untuk bayaran sekali. Debit terus, ansuran dan bank luar negara tak sesuai untuk langganan. */
    public const WAYS = [1 => 'FPX', 23 => 'FPX Business', 5 => 'DuitNow Online', 6 => 'DuitNow QR', 12 => 'Cards', 16 => "Touch 'n Go", 17 => 'Boost', 18 => 'GrabPay', 21 => 'ShopeePay'];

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
        $n = 1;
        do {
            $r = $this->call('get', '/portals?'.http_build_query(['portal_key' => $this->link->account, 'page' => $n]))->json() ?? [];
            $p = collect($r['data'] ?? $r)->first(fn ($p) => is_array($p) && ($p['portal_key'] ?? null) === $this->link->account);
        } while (! $p && ++$n <= min(20, (int) ($r['meta']['last_page'] ?? 1)));
        $p || throw new GatewayError(__('Bayarcash has no portal with this key.'));
        $has = is_array($p['payment_channels'] ?? null) ? array_map(fn ($c) => (int) (is_array($c) ? $c['id'] ?? 0 : $c), $p['payment_channels']) : [1];
        $on = array_values(array_intersect(array_keys(self::WAYS), $has));
        $on || throw new GatewayError(__('This Bayarcash portal has no payment method we can use. Turn on FPX there first.'));
        $this->link->ways = array_fill_keys($on, true);
    }

    public function create(Pay $p): array
    {
        $d = array_filter(['portal_key' => $this->link->account, 'order_number' => $p->code, 'amount' => self::rm($p), 'payer_name' => self::who($p), 'payer_email' => self::email($p), 'return_url' => $this->link->back(), 'callback_url' => $this->hook()]);
        // Satu saluran dihantar sebagai nombor, beberapa saluran sebagai senarai. Pembayar memilih di halaman mereka.
        $use = array_keys(array_filter($this->link->ways ?? [])) ?: [1];
        $d['payment_channel'] = count($use) > 1 ? $use : $use[0];
        $d['checksum'] = $this->hash(['payment_channel', 'order_number', 'amount', 'payer_name', 'payer_email'], ['payment_channel' => implode(',', $use)] + $d);
        $r = $this->call('post', '/payment-intents', $d)->json();
        $r = is_array($r['data'] ?? null) ? $r['data'] : $r;

        return ['ref' => self::text($r ?? [], 'id') ?: throw $this->strange(), 'url' => $this->page($r['url'] ?? null)];
    }

    /** Satu nombor boleh ada beberapa cubaan. Yang berjaya didahulukan. */
    public function find(Pay $p): Fact
    {
        $r = $this->call('get', '/transactions?order_number='.rawurlencode($p->code))->json() ?? [];
        $all = collect($r['data'] ?? $r)->filter(fn ($t) => is_array($t) && self::text($t, 'order_number') === $p->code);
        $t = $all->first(fn ($t) => self::text($t, 'status') === '3') ?? $all->first(fn ($t) => in_array(self::text($t, 'status'), ['0', '1', '6'], true)) ?? $all->first();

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

        $f = $type ? self::NEWS : self::BACK;
        $x = self::text($d, 'checksum');

        // Dokumen mereka menyuruh jarak di hujung dibuang dahulu, tapi nilai asal pun diterima.
        return hash_equals($this->hash($f, $d), $x) || hash_equals($this->hash($f, array_map(fn ($v) => is_string($v) ? trim($v) : $v, $d)), $x) ? $this->fact($d) : null;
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

        return new Fact(self::text($d, 'order_number'), paid: $s === '3', failed: in_array($s, ['2', '4', '5', '7'], true), amount: in_array(self::text($d, 'currency'), ['', 'MYR'], true) ? Fact::sen($d['amount'] ?? null) : -1, at: Fact::time($d['datetime'] ?? $d['created_at'] ?? null));
    }
}
