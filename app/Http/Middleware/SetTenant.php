<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Once;

class SetTenant
{
    /** Masih boleh dibuat walaupun langganan dah tamat. */
    private const ALWAYS = ['logout', 'account', 'account/*', 'billing', 'billing/*', 'owner', 'owner/*', 'pay/*'];

    public function handle(Request $r, Closure $next)
    {
        // Jawapan yang diingat dalam permintaan lepas tak boleh dipakai semula.
        Once::flush();
        $u = $r->user();
        $why = ! $u->active ? __('This account is closed. Ask your IT admin.') : ($u->team->blocked_at && ! $u->operator ? __('This company is suspended. Contact :app support.', ['app' => config('app.name')]) : null);
        if ($why) {
            Auth::logout();
            $r->session()->invalidate();

            return $r->expectsJson() ? response()->json(['message' => $why], 403) : redirect()->route('login')->withErrors(['email' => $why]);
        }
        app(Tenant::class)->id = $u->team_id;
        app(Tenant::class)->by = $u;
        if ($u->team->locked() && ! $r->isMethodSafe() && ! $r->is(...self::ALWAYS)) {
            $why = $u->isAdmin() ? __('Your plan has ended. Choose a plan to make changes again.') : __('The plan for this company has ended. Ask your IT admin.');

            return $r->expectsJson() ? response()->json(['message' => $why], 423) : back()->withErrors(['plan' => $why]);
        }

        return $next($r);
    }
}
