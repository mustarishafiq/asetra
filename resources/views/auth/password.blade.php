<x-auth :$title><form method="post" action="{{ $action }}" class="fm">@csrf @if ($token)<input type="hidden" name="token" value="{{ $token }}">@endif<div><h2 style="font-size:24px">{{ $title }}</h2><p class="dim">{{ $about }}</p></div>
<x-f :l="__('Email')" n="email" :v="$email" type="email" autocomplete="username" required/><x-f :l="__('New password')" n="password" type="password" minlength="8" autocomplete="new-password" :hint="__('At least 8 characters.')" required autofocus/>
<button class="b p"><x-ico n="check"/>{{ __('Save password') }}</button></form></x-auth>
