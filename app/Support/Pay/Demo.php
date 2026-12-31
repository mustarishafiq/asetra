<?php

namespace App\Support\Pay;

use App\Models\Pay;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Bank contoh untuk mencuba aliran bayaran. Ditolak apabila sistem berjalan sebagai production. */
class Demo extends Gateway
{
    protected function host(): string
    {
        return '';
    }

    protected function auth(PendingRequest $h): PendingRequest
    {
        return $h;
    }

    public function check(): void
    {
        app()->isProduction() && throw new GatewayError(__('The demo bank only works outside production.'));
    }

    public function create(Pay $p): array
    {
        $this->check();

        return ['ref' => $p->code, 'url' => route('pay.demo', $p->code)];
    }

    public function find(Pay $p): Fact
    {
        return new Fact($p->code, paid: $p->status === 'paid', failed: (bool) $p->failed_at, amount: $p->amount);
    }

    public function news(Request $r): ?Fact
    {
        return null;
    }

    public function refIn(Request $r): ?string
    {
        return $r->string('pay')->value() ?: null;
    }
}
