@props(['at' => 'month'])
<div class="opts" style="grid-template-columns:repeat(2,minmax(0,1fr))" data-cycle>@foreach (['month' => __('Monthly'), 'year' => __('Yearly')] as $k => $l)<label class="opt"><input type="radio" name="cycle" value="{{ $k }}" @checked($k === $at)><span>{{ $l }}</span></label>@endforeach</div>
