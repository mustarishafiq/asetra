<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function show(Request $r)
    {
        return view('account', ['me' => $r->user()]);
    }

    public function save(Request $r)
    {
        $r->has('phone') && $r->merge(['phone' => User::phone($r->input('phone')) ?: null]);
        $d = $r->validate(['name' => 'required|string|max:80', 'phone' => ['nullable', 'regex:'.User::PHONE], 'face' => ['nullable', Rule::in(config('asetra.faces'))]], ['phone.*' => __('Enter a phone number, like 012 345 6789.')]);
        $r->user()->update(['name' => $d['name'], 'face' => $d['face'] ?? null] + ($r->has('phone') ? ['phone' => $d['phone']] : []));

        return siap(__('Your account is saved.'));
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current' => 'required|current_password', 'password' => 'required|string|min:8|max:200']);
        $r->user()->update(['password' => $d['password']]);
        // Peranti lain mesti masuk semula dengan kata laluan baru.
        Auth::logoutOtherDevices($d['password']);

        return siap(__('Your password has been changed.'));
    }

    public function theme(Request $r)
    {
        $r->user()->update(['dark' => $r->boolean('dark')]);

        return response()->noContent();
    }

    public function language(Request $r, string $to)
    {
        $r->user()?->update(['locale' => $to]);
        $r->user() || $r->session()->put(SetLocale::COOKIE, $to);

        return back()->withCookie(cookie()->forever(SetLocale::COOKIE, $to));
    }
}
