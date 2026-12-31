<?php

namespace App\Console\Commands;

use App\Support\PayDesk;
use Illuminate\Console\Command;

class Payments extends Command
{
    protected $signature = 'asetra:pay';

    protected $description = 'Semak bayaran online yang beritanya belum sampai';

    public function handle(): int
    {
        $this->info(PayDesk::sync().' disemak');

        return self::SUCCESS;
    }
}
