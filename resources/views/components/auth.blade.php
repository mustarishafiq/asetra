@props(['title', 'wide' => false])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><x-head :$title/></head><body><x-art-defs/>
<div class="au"><section class="l"><div class="hx"><a class="brand" href="{{ route('login') }}"><x-logo/><span>{{ config('app.name') }}</span></a><x-lang/></div><div class="tx"><h1>{{ __('Know who has what in your office') }}</h1><p>{{ __('Devices, software licences and stationery for every branch, in one place.') }}</p></div><x-hero-home/></section>
<main class="r2"><div @class(['fm', 'w' => $wide])>{{ $slot }}</div></main></div><dialog id="pop"></dialog><x-toast/></body></html>
