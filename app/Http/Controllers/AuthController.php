<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\Location;
use App\Models\Plan;
use App\Models\Team;
use App\Models\User;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login()
    {
        return view('auth.login');
    }

    public function enter(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string|max:200']);
        if (! Auth::validate(['email' => Str::lower($d['email']), 'password' => $d['password'], 'active' => true])) {
            throw ValidationException::withMessages(['email' => __('Wrong email or password.')]);
        }

        return $this->let($r, Auth::getLastAttempted());
    }

    public function signup(Request $r)
    {
        abort_unless(config('asetra.signup'), 404);

        return view('auth.signup', ['plans' => Plan::orderBy('sort')->get(), 'days' => config('asetra.trial_days')]);
    }

    public function join(Request $r)
    {
        abort_unless(config('asetra.signup'), 404);
        $r->merge(['email' => Str::lower(is_string($r->input('email')) ? $r->input('email') : '')]);
        $d = $r->validate([
            'plan' => 'required|integer|exists:plans,id', 'cycle' => 'required|in:month,year', 'team' => 'required|string|max:80', 'name' => 'required|string|max:80',
            'email' => 'required|email|max:190|unique:users', 'password' => 'required|string|min:8|max:200',
        ]);
        $u = self::open($d + ['locale' => app()->getLocale()]);
        Auth::login($u, true);
        $r->session()->regenerate();

        return siap(__(':team is ready. Your free trial ends on :date.', ['team' => $u->team->name, 'date' => tarikh($u->team->trial_ends_on)]), route('home'));
    }

    /** Syarikat baru bersama admin pertamanya. */
    public static function open(array $d): User
    {
        return DB::transaction(function () use ($d) {
            $p = Plan::findOrFail($d['plan']);
            $t = Team::create(['name' => $d['team'], 'plan_id' => $p->id, 'cycle' => $d['cycle'], 'price' => $p->price($d['cycle']), 'trial_ends_on' => today()->addDays(config('asetra.trial_days'))]);

            return User::create(['team_id' => $t->id, 'location_id' => $t->hasMany(Location::class)->withoutGlobalScope('team')->value('id'), 'role' => 'admin', 'department' => 'IT', 'locale' => $d['locale'] ?? null, 'name' => $d['name'], 'email' => $d['email'], 'password' => $d['password'] ?? null]);
        });
    }

    public function leave(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function forgot()
    {
        return view('auth.forgot');
    }

    public function sendReset(Request $r)
    {
        $d = $r->validate(['email' => 'required|email']);
        rescue(fn () => Password::sendResetLink(['email' => Str::lower($d['email']), 'active' => true]));

        // Jawapan sama untuk semua, supaya orang luar tak boleh semak e-mel siapa yang wujud.
        return back()->with('ok', __('If that email is registered, a link has been sent.'));
    }

    public function reset(Request $r, string $token)
    {
        return view('auth.password', ['action' => route('password.save'), 'token' => $token, 'email' => $r->query('email'), 'title' => __('New password'), 'about' => __('At least 8 characters.')]);
    }

    public function saveReset(Request $r)
    {
        $d = $r->validate(['token' => 'required|string', 'email' => 'required|email', 'password' => 'required|string|min:8|max:200']);
        $d['password_confirmation'] = $d['password'];
        $d['email'] = Str::lower($d['email']);
        if (Password::reset($d, fn (User $u, string $p) => $u->forceFill(['password' => $p, 'remember_token' => Str::random(60)])->save()) !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('This link has expired or the email does not match.')]);
        }

        return redirect()->route('login')->with('ok', __('Your password has been changed. Please log in.'));
    }

    public function invite(Request $r, string $token)
    {
        $u = $this->invited($token);
        app()->setLocale(SetLocale::chosen($r) ?? $u->preferredLocale());

        return view('auth.password', ['action' => route('invite', $token), 'token' => null, 'email' => $u->email, 'title' => __('Hi :who', ['who' => $u->name]), 'about' => __('Set a password to join :team.', ['team' => $u->team->name])]);
    }

    public function accept(Request $r, string $token)
    {
        $u = $this->invited($token);
        app()->setLocale(SetLocale::chosen($r) ?? $u->preferredLocale());
        $r->merge(['email' => Str::lower(is_string($r->input('email')) ? $r->input('email') : '')]);
        $d = $r->validate(['email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($u->id)], 'password' => 'required|string|min:8|max:200']);
        $u->forceFill($d + ['invite_hash' => null, 'invite_ends_at' => null, 'remember_token' => Str::random(60)])->save();
        // Orang lain mungkin masih masuk dalam browser ni.
        $r->session()->invalidate();

        return $this->let($r, $u);
    }

    /** Kata laluan dah betul. Masuk terus, atau minta kod dulu kalau dua langkah dihidupkan. */
    private function let(Request $r, User $u)
    {
        $r->session()->regenerate();
        if ($u->two_at) {
            $r->session()->put(TwoStep::WAITING, ['id' => $u->id, 'at' => now()->getTimestamp(), 'hash' => hash('sha256', (string) $u->password)]);

            return redirect()->route('login.code');
        }
        Auth::login($u, true);

        return redirect()->intended('/');
    }

    private function invited(string $token): User
    {
        return User::with('team')->where('invite_hash', hash('sha256', $token))->where('invite_ends_at', '>', now())->where('active', true)->firstOr(
            fn () => abort(404, __('This link has expired or was already used. Ask your IT admin for a new one.'))
        );
    }
}
