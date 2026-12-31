@props(['x'])
<article class="card sv"><a class="who" href="{{ route('repairs.show', $x) }}" data-pop><x-th n="i-{{ $x->asset->kind }}" l/><span class="tx"><strong>{{ $x->asset->name }}</strong><small>{{ $x->problem }}</small><small>{{ $x->asset->tag }}, {{ $x->asset->location->name }}@if ($x->status === 'done'), {{ rm($x->cost) }}@endif</small></span></a>
@if ($x->status !== 'done')<a class="b" href="{{ route('repairs.show', $x) }}" data-pop><x-ico :n="$x->status === 'new' ? 'wrench' : 'check'"/>{{ $x->status === 'new' ? __('Start repair') : __('Mark done') }}</a>@endif</article>
