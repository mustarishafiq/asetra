@php($no = $errors->any() && ! old('_token') ? $errors->first() : null)
@if ($m = $no ?? session('ok'))<div id="toast" role="status" @class(['no' => $no])><x-ico :n="$no ? 'alert' : 'check'"/><span>{{ $m }}</span></div>@endif
