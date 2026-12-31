<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** senangPay yang baharu, di atas DOKU. Rujukan: doku-developers.apidog.io. Alamat berita diisi dalam papan pemuka mereka. */
class Doku extends Gateway
{
    protected function host(): string
    {
        return $this->link->test ? 'https://api-sandbox.doku.com' : 'https://api.doku.com';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h->withBasicAuth($this->link->secret, '');
    }

    public function check(): void
    {
        try {
            $this->ask('ASETRA-CHECK');
        } catch (GatewayError $e) {
            // Nombor ini memang tiada. Yang penting kuncinya diterima.
            if ($e->what === 'invalid_client_id') {
                throw new GatewayError(__(':g did not accept these keys.', ['g' => $this->link->name()]), dead: true);
            }
            $e->gone || throw $e;
        }
    }

    public function create(Pay $p): array
    {
        $back = $this->link->back().'?pay='.$p->code;
        $phone = $p->user?->phone;
        $r = $this->signed('/v3/checkouts', array_filter([
            'id' => $p->code,
            'order' => ['amount' => $p->amount / 100, 'invoice_number' => $p->code, 'currency' => 'MYR', 'expired_at' => now()->addHour()->utc()->format('Y-m-d\TH:i:s\Z')],
            'checkout_experience' => ['language' => app()->getLocale() === 'ms' ? 'MY' : 'EN', 'auto_redirect' => true, 'retry_payment' => ['enabled' => true], 'callback_url' => $back, 'callback_url_result' => $back],
            'customer' => $phone ? ['id' => 'U'.$p->user->id, 'name' => trim(preg_replace("/[^a-zA-Z0-9 .\-\/,']+/", ' ', self::who($p))) ?: 'Asetra', 'email' => self::email($p), 'phone' => $phone] : null,
            'device_info' => self::device(),
        ]));

        return ['ref' => $p->code, 'url' => $this->page($r['payment']['checkout_url'] ?? null)];
    }

    public function find(Pay $p): Fact
    {
        return $this->fact($this->ask($p->code));
    }

    /** Kad masih memakai bentuk tandatangan yang lama, jadi kedua-duanya diterima. */
    public function news(Request $r): ?Fact
    {
        $id = (string) $r->header('Client-Id');
        $at = (string) $r->header('Request-Timestamp');
        if (! $this->link->sign || $id !== $this->link->account || ! $r->isMethod('post')) {
            return null;
        }
        $path = (string) parse_url($this->link->news(), PHP_URL_PATH);
        $sum = base64_encode(hash('sha256', $r->getContent(), true));
        $ok = hash_equals($this->sign([$id, $at, $path, $sum]), (string) $r->header('Signature'))
            || hash_equals($this->sign(["Client-Id:$id", 'Request-Id:'.$r->header('Request-Id'), "Request-Timestamp:$at", "Request-Target:$path", "Digest:$sum"]), (string) $r->header('Signature'));

        return $ok ? $this->fact(self::raw($r)) : null;
    }

    public function refIn(Request $r): ?string
    {
        $d = self::raw($r);

        return self::text(is_array($d['order'] ?? null) ? $d['order'] : [], 'invoice_number') ?: (self::text($d, 'pay') ?: null);
    }

    private function fact(array $d): Fact
    {
        $o = is_array($d['order'] ?? null) ? $d['order'] : [];
        $pay = is_array($d['payment'] ?? null) ? $d['payment'] : [];
        // Pesanan ada statusnya sendiri. Berita kad pula menyebutnya di bawah transaction.
        $s = strtoupper(self::text($pay, 'status') ?: (is_string($d['transaction']['status'] ?? null) ? $d['transaction']['status'] : ''));
        $order = strtoupper(self::text($o, 'status'));
        $paid = $order === 'PAID' || ($order === '' && $s === 'SUCCESS');
        $m = self::text($pay, 'channel') ?: (is_string($d['channel']['id'] ?? null) ? $d['channel']['id'] : '');

        return new Fact(self::text($o, 'invoice_number'), paid: $paid, shut: $order === 'EXPIRED', failed: ! $paid && $s === 'FAILED',
            amount: in_array(self::text($o, 'currency'), ['', 'MYR'], true) ? Fact::sen($o['amount'] ?? null) : -1,
            method: match (true) {
                $m === '' => null, str_contains($m, 'FPX') => 'fpx', str_contains($m, 'CARD') => 'card', default => 'other'
            });
    }

    private function ask(string $code): array
    {
        return $this->call('get', '/v3/checkouts/'.rawurlencode($code), [], $this->head())->json() ?? [];
    }

    private function signed(string $path, array $d): array
    {
        // Tandatangan dikira atas isi yang sama seperti yang dihantar, huruf demi huruf.
        $body = json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $h = $this->head();
        $h['Signature'] = $this->sign([$h['Client-Id'], $h['Request-Timestamp'], $path, base64_encode(hash('sha256', $body, true))]);

        return $this->call('post', $path, $body, $h)->json() ?? [];
    }

    /** @return array<string,string> */
    private function head(): array
    {
        return ['Client-Id' => $this->link->account, 'Request-Timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'API-Version' => 'arabica.2025-12-01'];
    }

    private function sign(array $lines): string
    {
        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', implode("\n", $lines), (string) $this->link->sign, true));
    }

    /** Wajib untuk e-dompet. */
    private static function device(): ?array
    {
        $ip = request()->ip();
        $u = (string) request()->userAgent();
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return null;
        }
        $pick = fn (array $all, string $else) => collect($all)->first(fn ($x) => str_contains($u, $x)) ?? $else;

        return ['platform' => 'WEB', 'browser' => $pick(['Edg', 'Firefox', 'Chrome', 'Safari'], 'Browser'), 'os' => $pick(['Android', 'iPhone', 'iPad', 'Windows', 'Mac OS', 'Linux'], 'Other'), 'ip_address' => $ip];
    }
}
