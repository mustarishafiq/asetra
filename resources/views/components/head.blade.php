@props(['title' => null, 'team' => null])
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="csrf" content="{{ csrf_token() }}"><meta name="theme-color" content="{{ auth()->user()?->dark ? '#0F1524' : '#EDF1FB' }}"><meta name="robots" content="noindex">
<title>{{ $title ? $title.' - ' : '' }}{{ $team?->brandName() ?? config('app.name') }}</title>
<link rel="icon" href="{{ asset('img/icon.svg') }}"><link rel="preload" href="{{ asset('font/jakarta.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
