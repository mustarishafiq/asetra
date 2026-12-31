<?php

namespace App\Support\Pay;

use App\Models\Pay;
use App\Models\PayLink;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Satu gateway bayaran. Duit masuk terus ke akaun pemilik sistem. */
abstract class Gateway
{
    public function __construct(protected PayLink $link) {}

    public static function for(PayLink $l): self
    {
        return match ($l->kind) {
            'billplz' => new Billplz($l), 'chip' => new Chip($l), 'bayarcash' => new Bayarcash($l), 'senangpay' => new Senangpay($l), 'doku' => new Doku($l), 'securepay' => new Securepay($l), 'demo' => new Demo($l),
        };
    }

    /** Semak kunci dan akaun. Boleh melengkapkan $link, tapi tak menyimpannya. */
    abstract public function check(): void;

    /** @return array{ref:string,url:?string,test?:bool} url kosong bermaksud pembayar dihantar dengan borang, lihat form() */
    abstract public function create(Pay $p): array;

    abstract public function find(Pay $p): Fact;

    /** Berita atau pulangan yang tandatangannya sah. Kosong bermaksud tiada bukti, jadi gateway ditanya terus. */
    abstract public function news(Request $r): ?Fact;

    /** Nombor bayaran dalam berita yang belum tentu sah. */
    abstract public function refIn(Request $r): ?string;

    /** Tutup supaya tak boleh dibayar lagi. Tak semua gateway ada cara ini. */
    public function close(Pay $p): void {}

    /** @return array{0:string,1:array<string,string>}|null alamat dan isi borang */
    public function form(Pay $p): ?array
    {
        return null;
    }

    abstract protected function host(): string;

    abstract protected function auth(PendingRequest $h): PendingRequest;

    /** Alamat berita, atau kosong kalau laman ini belum boleh dicapai dari internet. */
    protected function hook(): ?string
    {
        return PayLink::reachable() ? $this->link->news() : null;
    }

    protected static function rm(Pay $p): string
    {
        return number_format($p->amount / 100, 2, '.', '');
    }

    /** Huruf dan nombor biasa sahaja, sebab sesetengah gateway menolak yang lain. */
    protected static function title(Pay $p): string
    {
        return trim(preg_replace('/[^A-Za-z0-9 ]+/', ' ', config('app.name'))).' '.($p->bill?->number ?? 'test');
    }

    protected static function who(Pay $p): string
    {
        return Str::limit($p->bill?->team?->name ?? $p->user?->name ?? 'Asetra', 120, '');
    }

    protected static function email(Pay $p): string
    {
        return $p->user?->email ?? '';
    }

    /**
     * Isi asal dibaca terus daripada permintaan. Laravel membuang jarak dan nilai kosong, dan itu merosakkan tandatangan.
     *
     * @return array<string,mixed>
     */
    protected static function raw(Request $r): array
    {
        if ($r->isMethod('get')) {
            parse_str((string) $r->server('QUERY_STRING'), $d);
        } elseif ($r->isJson()) {
            $d = json_decode($r->getContent(), true);
        } else {
            parse_str($r->getContent(), $d);
        }

        return is_array($d) ? $d : [];
    }

    protected static function text(array $d, string $k): string
    {
        return is_scalar($d[$k] ?? null) ? (string) $d[$k] : '';
    }

    /** Isi berbentuk teks dihantar tepat seperti adanya, untuk gateway yang menandatanganinya. */
    protected function call(string $method, string $path, array|string $d = [], array $head = []): Response
    {
        $name = $this->link->name();
        try {
            $h = $this->auth(Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(6)->timeout(15)->withHeaders($head));
            $r = is_array($d) && $d ? $h->$method($this->host().$path, $d) : (is_string($d) ? $h->withBody($d, 'application/json') : $h)->send(strtoupper($method), $this->host().$path);
        } catch (ConnectionException) {
            throw new GatewayError(__('Could not reach :g. Try again in a while.', ['g' => $name]));
        }
        if ($r->successful()) {
            return $r;
        }
        $what = $r->json('error.code');
        $what = is_string($what) ? $what : '';
        throw match (true) {
            // Satu bayaran yang dicurigai bukan bermaksud kuncinya rosak.
            in_array($r->status(), [401, 403], true) && $what !== 'fraud_suspected' => new GatewayError(__(':g did not accept these keys.', ['g' => $name]), dead: true),
            $r->status() === 404 => new GatewayError(__(':g could not find this record.', ['g' => $name]), gone: true, what: $what),
            $r->status() === 429 || $r->serverError() => new GatewayError(__(':g is busy. Try again in a few minutes.', ['g' => $name])),
            default => new GatewayError(__(':g refused: :why', ['g' => $name, 'why' => self::reason($r->json()) ?: $r->status()])),
        };
    }

    protected function strange(): GatewayError
    {
        return new GatewayError(__(':g gave an answer that was not expected.', ['g' => $this->link->name()]));
    }

    protected function page(mixed $url): string
    {
        return is_string($url) && str_starts_with($url, 'https://') ? $url : throw $this->strange();
    }

    /** Ayat pertama yang menerangkan masalah, walau di mana ia diletak. */
    private static function reason(mixed $j): string
    {
        $out = [];
        is_array($j) && array_walk_recursive($j, function ($x, $k) use (&$out) {
            is_string($x) && ! in_array($k, ['type', 'code'], true) && $out[] = $x;
        });

        return Str::limit(Str::squish(implode(' ', array_slice(array_unique($out), 0, 3))), 200);
    }
}
