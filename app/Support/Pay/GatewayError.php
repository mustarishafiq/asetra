<?php

namespace App\Support\Pay;

/** Mesejnya untuk pemilik sistem, bukan pelanggan. $dead: kunci ditolak. $gone: rekod tiada. */
class GatewayError extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $dead = false, public readonly bool $gone = false)
    {
        parent::__construct($message);
    }
}
