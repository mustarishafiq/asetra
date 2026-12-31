<?php

namespace App\Support\Pay;

use Illuminate\Support\Carbon;

/**
 * Keadaan satu bayaran, seperti yang gateway sendiri kata.
 * amount dan test kosong bermaksud berita ini tak menyebutnya.
 */
final readonly class Fact
{
    public function __construct(public string $ref, public bool $paid = false, public bool $shut = false, public bool $failed = false, public ?int $amount = null, public ?bool $test = null, public ?string $method = null, public ?Carbon $at = null) {}

    public static function time(mixed $t): ?Carbon
    {
        $z = config('app.timezone');
        try {
            return is_int($t) && $t > 0 ? Carbon::createFromTimestamp($t, $z) : (is_string($t) && $t !== '' ? Carbon::parse($t, $z)->setTimezone($z) : null);
        } catch (\Throwable) {
            return null;
        }
    }

    /** "249.00" kepada sen. */
    public static function sen(mixed $rm): ?int
    {
        $x = is_string($rm) ? str_replace(',', '', $rm) : $rm;

        return is_numeric($x) ? (int) round((float) $x * 100) : null;
    }
}
