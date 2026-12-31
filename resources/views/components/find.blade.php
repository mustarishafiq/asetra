@props(['hint', 'keep' => []])
<form class="filt" data-filter role="search">@foreach ($keep as $k)@if (is_string(request($k)))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif @endforeach
<label class="find"><x-ico n="search"/><span class="sr">{{ $hint }}</span><input type="search" name="q" value="{{ cari(request()) }}" placeholder="{{ $hint }}" autocomplete="off" maxlength="80"></label>{{ $slot }}</form>
