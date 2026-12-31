@props(['s' => null, 'kind', 'label' => null, 'hint' => null])
@php($l = $label ?? __('Supplier'))
{{-- Cari pembekal, atau taip nama baharu dan ia terus direkod. --}}
<div class="fs full" data-who="{{ route('suppliers.pick', ['kind' => $kind]) }}" data-lazy style="gap:6px"><input type="hidden" name="supplier_id" value="{{ $s?->id }}">
<span class="lb">{{ $l }}</span>
<div data-chosen @if (! $s) hidden @endif><div class="box who" style="padding:5px 5px 5px 9px"><span class="who" style="flex:1" data-face>@if ($s)<span class="mono s h{{ $s->id % 6 }}">{{ $s->mono() }}</span><span class="tx"><strong style="font-size:14.5px;letter-spacing:0">{{ $s->name }}</strong></span>@endif</span><button type="button" class="b i g" data-again aria-label="{{ __('Choose another supplier') }}"><x-ico n="x"/></button></div></div>
<div data-search @if ($s) hidden @endif><label class="find" style="box-shadow:inset 0 0 0 1px var(--edge);background:var(--in)"><x-ico n="truck"/><span class="sr">{{ $l }}</span><input type="search" name="supplier_name" maxlength="80" placeholder="{{ $hint ?? __('Search or add new (optional)') }}" autocomplete="off"></label><div class="res" data-res style="margin-top:6px" hidden></div></div></div>
