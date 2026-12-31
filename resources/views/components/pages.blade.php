@props(['r'])
@if ($r->hasPages())<nav class="pg" aria-label="{{ __('Pages') }}"><span>{{ __(':a to :b of :n', ['a' => $r->firstItem(), 'b' => $r->lastItem(), 'n' => number_format($r->total())]) }}</span>
@foreach ([[$r->previousPageUrl(), 'left', __('Previous')], [$r->nextPageUrl(), 'right', __('Next')]] as [$u, $i, $l])@if ($u)<a class="b i" href="{{ $u }}" aria-label="{{ $l }}"><x-ico :n="$i"/></a>@else<button class="b i" disabled aria-label="{{ $l }}"><x-ico :n="$i"/></button>@endif @endforeach</nav>@endif
