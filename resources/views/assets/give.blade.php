<x-pop :title="__('Hand over device')" :action="route('request.device', $a)" key="assets"><div class="box who"><x-th n="i-{{ $a->kind }}"/><span class="tx"><strong>{{ $a->name }}</strong><small>{{ $a->tag }}</small></span></div>
<x-who :label="__('Who is it for?')" :u="$who"/>@include('assets.days')<x-needs kind="device" :total="$a->price"/>
<x-slot:foot><button class="b p"><x-ico n="check"/>{{ $steps ? __('Send') : __('Hand over') }}</button></x-slot></x-pop>
