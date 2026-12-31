<?php

namespace App\Providers;

use App\Http\Middleware\SetLocale;
use App\Support\Tenant;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        if ($p = config('app.trusted_proxies')) {
            TrustProxies::at($p === '*' ? '*' : array_map('trim', explode(',', $p)));
        }
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject(__('Change your :app password', ['app' => config('app.name')]))->greeting(__('Hi :who', ['who' => $user->name]))
            ->line(__('Press the button below to set a new password. The link expires in one hour.'))
            ->action(__('Change password'), route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line(__('If you did not ask for this, ignore this email.'))->salutation(config('app.name')));
        // Bahasa yang baru dipilih di skrin log masuk jadi pilihan akaun.
        Event::listen(function (Login $e) {
            $new = session()->pull(SetLocale::COOKIE) ?? $e->user->locale ?? SetLocale::chosen(request());
            $new === $e->user->locale || $e->user->forceFill(['locale' => $new])->save();
        });
        // SQLite dengan PHP bawah 8.4 abaikan transaction_mode IMMEDIATE. Tulisan kosong ini ambil kunci di awal,
        // supaya dua orang yang menyimpan serentak menunggu giliran dan bukan gagal.
        Event::listen(function (TransactionBeginning $e) {
            if (PHP_VERSION_ID < 80400 && $e->connection->getDriverName() === 'sqlite' && $e->connection->transactionLevel() === 1) {
                try {
                    $e->connection->getPdo()->exec('update teams set id = id where 0');
                } catch (\PDOException $x) {
                    str_contains($x->getMessage(), 'no such table') || throw $x;
                }
            }
        });
        Gate::define('admin', fn ($u) => $u->isAdmin());
        Gate::define('stock', fn ($u) => $u->isAdmin() || ($u->role === 'branch' && $u->location_id));
        // Pemilik sistem, dilantik dengan asetra:owner. Bukan peranan dalam syarikat.
        Gate::define('reports', fn ($u) => $u->reads());
        Gate::define('operator', fn ($u) => $u->operator && $u->active);
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(6)->by(Str::lower(is_string($r->input('email')) ? $r->input('email') : '').'|'.$r->ip()), Limit::perMinute(30)->by($r->ip()),
        ]);
        RateLimiter::for('signup', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
        // Kunci lesen tak boleh disedut sekali gus.
        RateLimiter::for('key', fn (Request $r) => Limit::perMinute(12)->by('key|'.$r->user()?->id));
    }
}
