@props(['name', 'all', 'opts'])
<select name="{{ $name }}" aria-label="{{ $all }}"><option value="">{{ $all }}</option>@foreach ($opts as $k => $l)<option value="{{ $k }}" @selected((string) request($name) === (string) $k)>{{ $l }}</option>@endforeach</select>
