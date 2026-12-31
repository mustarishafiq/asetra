@php($mine = $a->user_id === auth()->id()) @php($free = $a->status === 'free' && ! $a->repair()->exists())
<x-pop :title="$a->name" :action="$free ? route('request.device', $a) : null"><div class="box who"><x-th n="i-{{ $a->kind }}" l/><span class="tx" style="flex:1"><strong>{{ $a->name }}</strong><small>{{ $a->tag }}, {{ $a->location->name }}</small></span><x-tag :b="$mine ? [__('Yours'), 'blue'] : $a->badge()"/></div>
@if ($free)@include('assets.days')<x-needs kind="device" :total="$a->price"/>@elseif ($mine)<p class="dim">{{ $a->due_on ? $a->dueText().'. ' : '' }}{{ __('If it is broken, tell your IT admin and give them the tag above.') }}</p>@endif
@if ($free)<x-slot:foot><button class="b p"><x-ico n="check"/>{{ __('Send request') }}</button></x-slot> @endif</x-pop>
