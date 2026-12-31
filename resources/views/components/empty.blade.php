@props(['n', 'title'])<div {{ $attributes->class('card em') }}><x-art :$n/><h2>{{ $title }}</h2>{{ $slot }}</div>
