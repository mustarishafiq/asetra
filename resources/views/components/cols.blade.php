@props(['lines', 'rows'])
{{-- Lajur bersusun dengan satu paksi. Nilai penuh ada pada tuding, fokus dan jadual. --}}
@php
    $rows = array_values($rows); $mx = max(1, max([1, ...array_column($rows, 'sum')])) / 100; $u = 10 ** floor(log10($mx));
    $top = collect([1, 2, 4, 5, 10])->first(fn ($x) => $x * $u >= $mx) * $u; $n = count($rows); $st = max(1, (int) ceil($n / 13));
    $say = fn ($v) => $v >= 1000000 ? 'RM'.round($v / 1000000, 1).'M' : ($v >= 10000 ? 'RM'.round($v / 1000, 1).'K' : 'RM'.number_format($v, $v && $v < 2 ? 1 : 0));
@endphp
<div class="plot">@if (count($lines) > 1)<ul class="lgh">@foreach ($lines as $l)<li><i class="dot" style="--c:var(--{{ $l[1] }})"></i>{{ __($l[0]) }}</li>@endforeach</ul>@endif
<div class="pl2"><div class="ax" aria-hidden="true"><span>{{ $say($top) }}</span><span>{{ $say($top / 2) }}</span><span>0</span></div>
<div><div class="cols ax2" @style(['gap:3px' => $n > 14])>@foreach ($rows as $m)<div tabindex="0"><span><b>{{ $m['label'] }}: {{ rm($m['sum']) }}</b>@if (count($lines) > 1)@foreach ($lines as $k => $l)@if ($m['by'][$k] ?? 0)<br>{{ __($l[0]) }}: {{ rm($m['by'][$k]) }}@endif @endforeach @endif</span><div class="stk" style="height:{{ $m['sum'] ? max(1.5, round($m['sum'] / 100 / $top * 100, 1)) : 0 }}%">@foreach ($lines as $k => $l)@if ($m['by'][$k] ?? 0)<i style="flex:{{ $m['by'][$k] }} 0 0;background:var(--{{ $l[1] }})"></i>@endif @endforeach</div></div>@endforeach</div>
<div class="colx" aria-hidden="true" @style(['gap:3px' => $n > 14])>@foreach ($rows as $m)<span>{{ $loop->index % $st ? '' : $m['short'] }}</span>@endforeach</div></div></div></div>
