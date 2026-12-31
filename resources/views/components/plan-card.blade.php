@props(['p', 'on' => false, 'cycle' => 'month', 'now' => false])
<label class="pk card"><input type="radio" name="plan" value="{{ $p->id }}" @checked($on) required><span class="pic t-{{ $p->tint }}"><x-art n="i-{{ $p->pic }}"/></span><span class="tx"><strong>{{ $p->name }}@if ($now) <span class="tag t-green">{{ __('Current') }}</span>@endif</strong>
@foreach (['month' => __('a month'), 'year' => __('a year')] as $c => $l)<span class="pr" data-cy="{{ $c }}" @if ($c !== $cycle) hidden @endif>{{ rm($p->price($c)) }} <small>{{ $l }}</small></span>@endforeach
<ul class="dim">@foreach ($p->limits() as $x)<li>{{ $x }}</li>@endforeach</ul></span></label>
