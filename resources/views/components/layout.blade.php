@props(['title', 'key' => null, 'owner' => false, 'back' => null, 'add' => null, 'addto' => null])
@php
    $me = auth()->user(); $team = $me->team; $menu = App\Support\Menu::of($me, $owner);
    $dock = $owner || count($menu) <= 5 ? $menu : collect($menu)->whereIn('key', ['home', 'assets', 'licences', 'approvals'])->values()->all();
    $rest = $owner || count($menu) <= 5 ? 0 : collect($menu)->whereNotIn('key', ['home', 'assets', 'licences', 'approvals'])->sum('n');
    $state = $owner ? 'free' : $team->state();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @class(['dk' => $me->dark]) @if ($team->colour !== 'blue' && ! $owner) style="--p:{{ config("asetra.colours.$team->colour") }}" @endif>
<head><x-head :$title :$team/></head>
<body>
<x-art-defs/>
<div class="app">
    <aside class="side">
        <a class="brand" href="{{ $owner ? route('owner.home') : route('home') }}">@if ($team->logo && ! $owner)<img src="{{ route('logo', $team) }}?{{ md5($team->logo) }}" alt="">@else<x-logo/>@endif<span>{{ $owner ? config('app.name') : $team->brandName() }}@if ($owner)<small>{{ __('Platform owner') }}</small>@endif</span></a>
        <nav class="nav" aria-label="{{ __('Menu') }}">@foreach ($menu as $m)<a href="{{ $m['url'] }}" @if ($m['key'] === $key) aria-current="page" @endif><x-ico :n="$m['icon']"/>{{ $m['label'] }}@if ($m['n'])<span class="n">{{ $m['n'] }}</span>@endif</a>@endforeach</nav>
        <a class="me" href="{{ route('account') }}" data-pop><x-face :u="$me"/><span><strong>{{ $me->name }}</strong><small>{{ $owner ? __('Platform owner') : $team->name }}</small></span><x-ico n="right" s="16"/></a>
    </aside>
    <main class="main">
        <header class="top">
            @if ($back)<a class="b i" href="{{ $back }}" aria-label="{{ __('Back') }}"><x-ico n="left"/></a>@endif
            <h1>{{ $title }}</h1>
            <span class="tog"><x-lang/></span>
            <button type="button" class="b i tog" data-dark aria-label="{{ __('Dark mode') }}" aria-pressed="{{ $me->dark ? 'true' : 'false' }}"><x-ico :n="$me->dark ? 'sun' : 'moon'"/></button>
            @unless ($owner)<a class="b" href="{{ route('scanner') }}" data-pop aria-label="{{ __('Scan QR') }}"><x-ico n="scan"/><span>{{ __('Scan QR') }}</span></a>@endunless
            @if ($add)<a class="b p" href="{{ $addto }}" data-pop aria-label="{{ $add }}"><x-ico n="plus"/><span>{{ $add }}</span></a>@endif
            <a class="mob" href="{{ route('account') }}" data-pop aria-label="{{ __('Account') }}"><x-face :u="$me"/></a>
        </header>
        <div class="view">
            @if ($me->isAdmin() && in_array($state, ['late', 'ended'], true))
                <div class="note t-red"><x-ico n="alert"/><span><strong>{{ $state === 'late' ? __('Payment is overdue') : __('Your plan has ended') }}</strong>{{ $state === 'late' ? __('Pay before :date to keep making changes.', ['date' => tarikh($team->paid_until->copy()->addDays(config('asetra.grace_days')))]) : __('You can still view and export everything. Choose a plan to make changes.') }}</span><a class="b" href="{{ route('billing') }}"><x-ico n="crown"/>{{ __('View plan') }}</a></div>
            @elseif ($me->isAdmin() && $state === 'trial' && $key === 'home' && hari($team->trial_ends_on) <= 7)
                <div class="note t-amber"><x-ico n="clock"/><span><strong>{{ trans_choice('{0} Your trial ends today|{1} 1 day left in your trial|[2,*] :n days left in your trial', hari($team->trial_ends_on), ['n' => hari($team->trial_ends_on)]) }}</strong>{{ __('Your data stays after the trial.') }}</span><a class="b" href="{{ route('billing') }}"><x-ico n="crown"/>{{ __('View plan') }}</a></div>
            @endif
            @if (session('link'))<div class="note t-green"><x-ico n="mail"/><span><strong>{{ __('Invitation link') }}</strong>{{ __('Sent by email. You can also copy it. It works once, for 7 days.') }}</span><button type="button" class="b" data-copy="{{ session('link') }}" data-done="{{ __('Copied') }}"><x-ico n="copy"/><span>{{ __('Copy link') }}</span></button></div>@endif
            {{ $slot }}
        </div>
    </main>
</div>
<nav class="dock" aria-label="{{ __('Menu') }}">@foreach ($dock as $m)<a href="{{ $m['url'] }}" @if ($m['key'] === $key) aria-current="page" @endif><x-ico :n="$m['icon']" s="22"/>{{ $m['label'] }}@if ($m['n'])<span class="n">{{ $m['n'] > 99 ? '99+' : $m['n'] }}</span>@endif</a>@endforeach
    @if (count($dock) < count($menu))<a href="{{ route('more') }}" data-pop @unless (collect($dock)->contains('key', $key)) aria-current="page" @endunless><x-ico n="dots" s="22"/>{{ __('More') }}@if ($rest)<span class="n">{{ $rest > 99 ? '99+' : $rest }}</span>@endif</a>@endif</nav>
<dialog id="pop" aria-labelledby="pop-t"></dialog>
<x-toast/>
<template id="say">{{ json_encode(['fail' => __('Something went wrong. Check your connection and try again.'), 'old' => __('This page is out of date. Refresh it and try again.'), 'sure' => __('Tap again to confirm'), 'cam' => __('Point the camera at the QR label'), 'https' => __('The camera only works on a secure (https) address.'), 'deny' => __('The camera is not allowed. Allow it in the browser settings.'), 'nocam' => __('No camera was found.'), 'start' => __('Starting the camera'), 'items' => __(':n items'), 'item' => __('1 item'), 'copied' => __('Copied')]) }}</template>
</body>
</html>
