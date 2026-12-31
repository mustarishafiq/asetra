<?php

namespace App\Console\Commands;

use App\Http\Controllers\AuthController;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class Owner extends Command
{
    protected $signature = 'asetra:owner {email} {--name=} {--company=} {--off : Buang akses pemilik}';

    protected $description = 'Lantik pemilik sistem. Akaun dan syarikat dibuat kalau belum ada';

    public function handle(): int
    {
        $e = Str::lower($this->argument('email'));
        $u = User::where('email', $e)->first();
        if ($this->option('off')) {
            $u?->forceFill(['operator' => false])->save();
            $this->info($u ? 'Akses dibuang.' : 'Tiada akaun.');

            return self::SUCCESS;
        }
        if (! $u) {
            $u = AuthController::open(['plan' => Plan::orderByDesc('sort')->value('id'), 'cycle' => 'month', 'team' => $this->option('company') ?: 'Asetra', 'name' => $this->option('name') ?: Str::before($e, '@'), 'email' => $e]);
        }
        $u->forceFill(['operator' => true])->save();
        // Syarikat sendiri percuma dan tanpa had.
        $u->team->update(['free' => true]);
        $u->password || $this->line('Tetapkan kata laluan: '.$u->newInvite());
        $this->info("$e ialah pemilik sistem.");

        return self::SUCCESS;
    }
}
