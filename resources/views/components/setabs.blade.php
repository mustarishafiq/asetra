@props(['at'])
<nav class="tabs" aria-label="{{ __('Settings') }}">@foreach (['settings' => 'Approvals', 'settings.staff' => 'Staff', 'settings.locations' => 'Locations', 'billing' => 'Plan', 'settings.brand' => 'Brand'] as $k => $l)<a href="{{ route($k) }}" @if ($k === $at) aria-current="page" @endif>{{ __($l) }}</a>@endforeach</nav>
