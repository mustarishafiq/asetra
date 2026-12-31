@props(['l', 'n', 'on' => false, 'hint' => null])
<label class="sw"><span><strong>{{ $l }}</strong>@if ($hint)<small>{{ $hint }}</small>@endif</span><input type="checkbox" name="{{ $n }}" value="1" @checked($on) {{ $attributes }}><i></i></label>
