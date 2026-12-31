@props(['l', 'n', 'v' => null, 'full' => false, 'hint' => null, 'opts' => null])
<label @class(['f', 'full' => $full, 'bad' => $errors->has($n)])><span>{{ $l }}</span>
@if ($opts !== null)<select name="{{ $n }}" {{ $attributes }}>@foreach ($opts as $k => $x)<option value="{{ $k }}" @selected((string) old($n, $v) === (string) $k)>{{ $x }}</option>@endforeach</select>
@elseif ($slot->isNotEmpty()){{ $slot }}
@else<input name="{{ $n }}" value="{{ old($n, $v) }}" {{ $attributes->merge(['type' => 'text']) }}>@endif
@if ($hint)<small>{{ $hint }}</small>@endif @error($n)<span class="err">{{ $message }}</span>@enderror</label>
