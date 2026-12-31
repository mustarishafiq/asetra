<?php

namespace App\Support\Pay;

use App\Models\Pay;
use App\Models\PayLink;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Billplz API v3. Rujukan: support.billplz.com/api */
class Billplz extends Gateway
{
    protected function host(): string
    {
        return $this->link->test ? 'https://www.billplz-sandbox.com' : 'https://www.billplz.com';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h->withBasicAuth($this->link->secret, '');
    }

    public function check(): void
    {
        PayLink::reachable() || throw new GatewayError(__('Billplz needs this system to be on a public https address first.'));
        try {
            $this->call('get', '/api/v3/collections/'.rawurlencode($this->link->account));
        } catch (GatewayError $e) {
            throw $e->gone ? new GatewayError(__('Billplz has no collection with this ID.')) : $e;
        }
    }

    public function create(Pay $p): array
    {
        $r = $this->call('post', '/api/v3/bills', ['collection_id' => $this->link->account, 'email' => self::email($p), 'name' => self::who($p), 'amount' => $p->amount, 'description' => self::title($p),
            'callback_url' => $this->link->news(), 'redirect_url' => $this->link->back(), 'reference_1_label' => 'Invoice', 'reference_1' => $p->code, 'deliver' => false])->json();
        if (! is_string($r['id'] ?? null) || (int) ($r['amount'] ?? 0) !== $p->amount) {
            throw $this->strange();
        }

        return ['ref' => $r['id'], 'url' => $this->page($r['url'] ?? null)];
    }

    public function find(Pay $p): Fact
    {
        return $this->fact($this->call('get', '/api/v3/bills/'.rawurlencode($p->ref))->json() ?? []);
    }

    public function close(Pay $p): void
    {
        $this->call('delete', '/api/v3/bills/'.rawurlencode($p->ref));
    }

    public function news(Request $r): ?Fact
    {
        [$d, $under] = self::part($r);
        $x = self::text($d, 'x_signature');
        unset($d['x_signature']);
        if ($x === '' || ! $this->link->sign || array_filter($d, 'is_array')) {
            return null;
        }

        return hash_equals(hash_hmac('sha256', self::source($d, $under), $this->link->sign), $x) ? $this->fact($d) : null;
    }

    public function refIn(Request $r): ?string
    {
        return self::text(self::part($r)[0], 'id') ?: null;
    }

    /** Berita ialah isi biasa. Pulangan pembayar pula dibungkus dalam billplz[...]. */
    private static function part(Request $r): array
    {
        $d = self::raw($r);

        return is_array($d['billplz'] ?? null) ? [$d['billplz'], 'billplz'] : [$d, ''];
    }

    /** Setiap pasangan kunci dan nilai, disusun tanpa mengira huruf besar, dicantum dengan "|". */
    public static function source(array $d, string $under = ''): string
    {
        $all = array_map(fn ($k, $v) => $under.$k.$v, array_keys($d), $d);
        usort($all, 'strcasecmp');

        return implode('|', $all);
    }

    private function fact(array $d): Fact
    {
        $paid = in_array($d['paid'] ?? false, [true, 'true'], true);

        return new Fact(self::text($d, 'id'), paid: $paid, shut: ($d['state'] ?? '') === 'deleted', failed: ! $paid && ! isset($d['state']) && ($d['transaction_status'] ?? '') !== 'pending', amount: is_numeric($d['amount'] ?? null) ? (int) $d['amount'] : null, at: Fact::time($d['paid_at'] ?? null));
    }
}
