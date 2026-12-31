@props(['title', 'action' => null, 'foot' => null, 'key' => null, 'after' => null])
@if (request()->header('X-Pop'))
    @include('components.pop-in')
@else
    <x-layout :$title :$key><div class="card page">@include('components.pop-in')</div></x-layout>
@endif
