<?php

namespace App\Support\Pay;

/** Mesejnya untuk pemilik sistem, bukan pelanggan. $dead: kunci ditolak. $gone: rekod tiada. $what: kod ralat mereka sendiri. */
class GatewayError extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $dead = false, public readonly bool $gone = false, public readonly string $what = '')
    {
        parent::__construct($message);
    }
}
