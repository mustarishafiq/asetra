@props(["n", "t" => null, "l" => false])<span {{ $attributes->class(["th", "l" => $l, $t ? "t-$t" : ""]) }}><x-art :$n/></span>
