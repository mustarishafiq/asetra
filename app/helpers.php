<?php

use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/** Sen kepada RM. Sen ditunjuk hanya kalau ada: RM132, RM61.50. */
function rm(int $sen, bool $full = false): string
{
    return ($sen < 0 ? '-' : '').'RM'.number_format(abs($sen) / 100, $full || $sen % 100 ? 2 : 0);
}

/** Duit yang ditaip orang kepada sen, tanpa ralat titik perpuluhan. */
function sen(string|int|float|null $rm): int
{
    return (int) round((float) str_replace([',', ' ', 'RM'], '', (string) $rm) * 100);
}

function tarikh(?CarbonInterface $d): string
{
    return $d ? $d->copy()->locale(app()->getLocale())->translatedFormat($d->year === today()->year ? 'j M' : 'j M Y') : '';
}

/** Hari dari hari ini. Negatif kalau dah lepas. */
function hari(CarbonInterface $d): int
{
    return (int) today()->diffInDays($d->copy()->startOfDay(), false);
}

/** Satu jawapan untuk borang dalam pop-up (JSON) dan borang biasa. */
function siap(string $msg, ?string $go = null)
{
    session()->flash('ok', $msg);

    return request()->expectsJson() ? response()->json(['go' => $go]) : ($go ? redirect($go) : back());
}

/** Perkataan carian yang selamat untuk LIKE. */
function cari(Request $r, string $key = 'q'): string
{
    return trim(mb_substr(is_string($r->input($key)) ? $r->input($key) : '', 0, 80));
}
function seperti(string $q): string
{
    return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
}
