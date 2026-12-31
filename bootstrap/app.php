<?php

use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up',
        // Berita gateway datang tanpa sesi dan tanpa token borang.
        then: fn () => Route::middleware('throttle:240,1')->group(__DIR__.'/../routes/pay.php'))
    ->withMiddleware(function (Middleware $m): void {
        $m->alias(['tenant' => SetTenant::class]);
        $m->web(append: [SetLocale::class, SecureHeaders::class]);
        $m->authenticateSessions();
        // Syarikat mesti ditetapkan sebelum rekod dalam URL dicari.
        $m->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenant::class);
        $m->prependToPriorityList(before: SetTenant::class, prepend: SetLocale::class);
        // Pautan dalam e-mel dibina daripada alamat permintaan, jadi alamat palsu tak boleh diterima.
        $m->trustHosts(at: fn () => ['^(.+\.)?'.preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST)).'$'], subdomains: false);
        $m->redirectGuestsTo(fn () => route('login'));
        $m->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $e): void {})->create();
