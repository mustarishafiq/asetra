<x-layout :title="__('QR labels')" key="assets" :back="route('assets')">
<div class="card pad who np" style="flex-wrap:wrap"><x-th n="i-qr"/><span class="tx" style="flex:1"><strong>{{ trans_choice('{1} 1 label|[0,*] :n labels', $rows->count(), ['n' => $rows->count()]) }}</strong><small>{{ __('Print on A4 at 100% size, then cut or use sticker paper.') }}</small></span><button type="button" class="b p" data-print><x-ico n="print"/>{{ __('Print') }}</button></div>
<div style="overflow-x:auto"><div class="lab">@foreach ($rows as $a)<div><span class="qr">{!! App\Support\TwoStep::qr(route('scan', $a->code)) !!}</span><span><b>{{ $a->tag }}</b><em>{{ $a->name }}</em><small>{{ $team->brandName() }}</small></span></div>@endforeach</div></div>
</x-layout>
