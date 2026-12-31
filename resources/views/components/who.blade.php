@props(['u' => null, 'label', 'me' => null])
{{-- Cari orang di pelayan, jadi sesuai untuk berapa ramai staf pun. --}}
<div class="fs" data-who="{{ route('people.pick') }}" style="gap:8px"><input type="hidden" name="user_id" value="{{ $u?->id }}">
<div class="kv" style="margin:0"><span class="lb">{{ $label }}</span><span class="dim sm" data-n></span></div>
<div data-chosen @if (! $u) hidden @endif><div class="box who"><span class="who" style="flex:1" data-face>@if ($u)<x-face :$u/><span class="tx"><strong>{{ $u->name }}</strong><small>{{ $u->sub() }}</small></span>@endif</span><button type="button" class="b i" data-again aria-label="{{ __('Choose someone else') }}"><x-ico n="x"/></button></div></div>
<div data-search @if ($u) hidden @endif><label class="find" style="box-shadow:inset 0 0 0 1px var(--edge);background:var(--in)"><x-ico n="search"/><span class="sr">{{ $label }}</span><input type="search" placeholder="{{ __('Search name or staff no.') }}" autocomplete="off"></label><div class="res" data-res style="margin-top:6px"></div></div>
</div>
