<x-pop :title="['device' => __('Add device'), 'licence' => __('Add licence'), 'stationery' => __('Add stationery')][$what]" :action="['device' => route('assets'), 'licence' => route('licences'), 'stationery' => route('stationery.store')][$what]">
@if ($what === 'device')@if ($room === 0)<div class="note t-amber"><x-ico n="alert"/><span><strong>{{ __('Your plan is full') }}</strong>{{ __('Change the plan to add more assets.') }}</span></div>@endif @include('assets.fields', ['a' => null])
@elseif ($what === 'licence')@include('licences.fields', ['l' => null])
@else @include('stock.fields', ['i' => null])@endif
<x-slot:foot>@if ($what === 'device')<a class="b" href="{{ route('import', 'assets') }}" data-pop><x-ico n="out"/>{{ __('Import') }}</a>@endif<button class="b p"><x-ico n="plus"/>{{ ['device' => __('Add device'), 'licence' => __('Add licence'), 'stationery' => __('Add item')][$what] }}</button></x-slot></x-pop>
