@if ($action)<form method="post" action="{{ $action }}" enctype="multipart/form-data" {{ $attributes->class('pop') }}>@csrf @else<div {{ $attributes->class('pop') }}>@endif
<header><h2 id="pop-t">{{ $title }}</h2><button type="button" class="b i g" data-close aria-label="{{ __('Close') }}"><x-ico n="x"/></button></header>
<div class="bd">{{ $slot }}</div>
@if ($foot && trim($foot) !== '')<footer>{{ $foot }}</footer>@endif
@if ($action)</form>@else</div>@endif
{{ $after ?? "" }}
