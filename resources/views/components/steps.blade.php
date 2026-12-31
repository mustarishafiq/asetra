@props(['a'])
@php($done = $a->status === 'yes')
<div>@if ($a->steps)<div class="stp" aria-hidden="true">@foreach ($a->steps as $i => $s)@if ($i)<i @class(['y' => isset($s['at']) || ($i === $a->step && $a->status === 'wait')])></i>@endif<b @class(['y' => isset($s['at']) && empty($s['no']), 'x' => ! empty($s['no']), 'c' => $a->status === 'wait' && $i === $a->step])>@if (! empty($s['no']))<x-ico n="x" s="15"/>@elseif (isset($s['at']))<x-ico n="check" s="15"/>@else{{ $i + 1 }}@endif</b>@endforeach</div>@endif
@if ($a->status === 'wait')<strong>{{ __('Waiting for :role', ['role' => __(config('asetra.roles.'.$a->steps[$a->step]['role']))]) }}</strong><div class="dim sm">{{ __('Step :a of :b', ['a' => $a->step + 1, 'b' => count($a->steps)]) }}</div>
@else<x-tag :b="$a->stateText()"/> <span class="dim sm">{{ tarikh($a->closed_at) }}{{ $a->steps ? '' : ', '.__('no approval needed') }}</span>@endif</div>
