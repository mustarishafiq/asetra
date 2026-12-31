@props(['kind', 'total', 'v' => 'wait'])
@php($r = App\Models\Rule::where('kind', $kind)->first())
@if ($r?->on)<div class="note t-violet" data-needs="{{ $r->min }}" @if ($total < $r->min) hidden @endif><x-ico n="clip"/><span><strong>{{ __('Needs approval') }}</strong>{{ collect($r->steps)->map(fn ($s) => __(config("asetra.roles.$s")))->implode(__(', then ')) }}</span></div>@endif
