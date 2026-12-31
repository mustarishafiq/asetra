<?php

namespace App\Console\Commands;

use App\Http\Controllers\AssetController;
use App\Models\Asset;
use App\Models\Licence;
use App\Models\Stock;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Letter;
use App\Support\Billing;
use App\Support\Post;
use App\Support\Tenant;
use Illuminate\Console\Command;

class Daily extends Command
{
    protected $signature = 'asetra:daily';

    protected $description = 'Peringatan harian: pulangan lewat, lesen, alat tulis dan invois';

    public function handle(): int
    {
        Team::whereNull('blocked_at')->with('plan')->chunkById(100, function ($teams) {
            foreach ($teams as $t) {
                // Masalah satu syarikat tak boleh menghentikan yang lain.
                rescue(fn () => $this->team($t));
            }
        });
        app(Tenant::class)->id = null;

        return self::SUCCESS;
    }

    private function team(Team $t): void
    {
        app(Tenant::class)->id = $t->id;
        $end = Billing::end($t);
        if (! $t->free && (! $end || $end->lte(today()->addDays(7)))) {
            $b = Billing::bill($t);
            // Sekali semasa invois dibuat, dan sekali lagi selepas lewat 3 hari.
            $b && (! $b->nudged_at || ($b->due_on->copy()->addDays(3)->isSameDay(today()) && ! $b->nudged_at->isToday())) && Billing::remind($b->load('team'));
        }
        if ($t->locked()) {
            return;
        }
        foreach (Asset::where('status', 'used')->whereNotNull('due_on')->with('user.team')->get() as $a) {
            // Hari kena pulang, sehari lewat, kemudian setiap minggu.
            in_array($n = -hari($a->due_on), [0, 1], true) || ($n > 0 && $n % 7 === 0) ? AssetController::remind($a) : null;
        }
        $lines = Licence::whereNotNull('ends_on')->get()->filter(fn ($l) => in_array(hari($l->ends_on), [30, 7, 1, 0], true))->map(fn ($l) => [':what expires on :date (:cost a year).', ['what' => $l->name, 'date' => $l->ends_on->format('d/m/Y'), 'cost' => rm($l->cost)]])->values()->all();
        if ($lines) {
            Post::send($this->admins($t), new Letter(['Licences to renew', []], $lines, 'View licences', route('licences')));
        }
        // Senarai beli setiap Isnin.
        if (today()->isMonday() && ($low = Stock::low()->count())) {
            Post::send($this->admins($t), new Letter(['Stationery is running low', []], [[':n items are at or below their minimum.', ['n' => $low]]], 'View buying list', route('stationery.buy')));
        }
    }

    private function admins(Team $t)
    {
        return User::where('team_id', $t->id)->where('role', 'admin')->where('active', true)->get();
    }
}
