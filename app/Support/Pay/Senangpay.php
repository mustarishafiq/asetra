<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Akaun senangPay yang lama, cara sambungan manual. Akaun baharu guna Doku. Rujukan: guide.senangpay.com. Alamat pulangan dan berita diisi dalam papan pemuka mereka. */
class Senangpay extends Gateway
{
    protected function host(): string
    {
        return 'https://app.senangpay.my';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h;
    }

    /** Jenis hash dipilih dalam akaun mereka, jadi kedua-duanya dicuba. */
    public function check(): void
    {
        $why = '';
        foreach (['sha256', 'md5'] as $a) {
            $this->link->algo = $a;
            $r = $this->ask('ASETRA-CHECK');
            $why = self::text($r, 'msg');
            if (self::text($r, 'status') === '1' || (! preg_match('/merchant|hash/i', $why) && preg_match('/not found|no (record|order|transaction|data)|not exist/i', $why))) {
                return;
            }
        }
        throw new GatewayError($why ? __(':g refused: :why', ['g' => 'senangPay', 'why' => mb_substr($why, 0, 200)]) : __(':g did not accept these keys.', ['g' => 'senangPay']), dead: true);
    }

    public function create(Pay $p): array
    {
        $d = ['detail' => str_replace(' ', '_', self::title($p)), 'amount' => self::rm($p), 'order_id' => $p->code];

        return ['ref' => $p->code, 'url' => $this->host().'/payment/'.rawurlencode($this->link->account).'?'.http_build_query($d + ['hash' => $this->hash($this->link->secret.implode('', $d)), 'name' => self::who($p), 'email' => self::email($p), 'phone' => (string) $p->user?->phone])];
    }

    public function find(Pay $p): Fact
    {
        $all = collect($this->ask($p->code)['data'] ?? [])->filter(fn ($x) => is_array($x));
        $s = fn ($x) => strtolower((string) data_get($x, 'payment_info.status'));
        $x = $all->first(fn ($x) => in_array($s($x), ['paid', '1'], true)) ?? $all->first();

        return $x ? new Fact($p->code, paid: in_array($s($x), ['paid', '1'], true), failed: in_array($s($x), ['failed', '0'], true), amount: Fact::sen(data_get($x, 'order_detail.grand_total')), at: Fact::time(data_get($x, 'payment_info.transaction_date'))) : new Fact($p->code);
    }

    public function news(Request $r): ?Fact
    {
        $d = self::raw($r);
        $src = $this->link->secret.self::text($d, 'status_id').self::text($d, 'order_id').self::text($d, 'transaction_id').self::text($d, 'msg');
        if (! $this->link->secret || self::text($d, 'order_id') === '' || ! hash_equals($this->hash($src), self::text($d, 'hash'))) {
            return null;
        }

        // Jumlahnya tak disebut, tapi ia dah dikunci oleh hash semasa pembayar dihantar ke sana.
        return new Fact($d['order_id'], paid: self::text($d, 'status_id') === '1', failed: self::text($d, 'status_id') === '0');
    }

    public function refIn(Request $r): ?string
    {
        return self::text(self::raw($r), 'order_id') ?: null;
    }

    private function ask(string $code): array
    {
        return $this->call('get', '/apiv1/query_order_status?'.http_build_query(['merchant_id' => $this->link->account, 'order_id' => $code, 'hash' => $this->hash($this->link->account.$this->link->secret.$code)]))->json() ?? [];
    }

    private function hash(string $s): string
    {
        return $this->link->algo === 'md5' ? md5($s) : hash_hmac('sha256', $s, (string) $this->link->secret);
    }
}
