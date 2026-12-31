<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\LicenceEvent;
use App\Models\Repair;
use App\Models\StockMove;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Duit yang keluar: beli peranti, lesen, servis dan alat tulis. Dijumlahkan ikut hari dalam pangkalan data. */
class Spend
{
    /** urutan carta tetap, supaya warna setiap jenis tak berubah */
    public const LINES = ['devices' => ['Devices', 'c1', 'i-laptop', 'blue'], 'licences' => ['Licences', 'c2', 'i-lesen', 'orange'], 'repairs' => ['Repairs', 'c4', 'a-alat', 'violet'], 'stationery' => ['Stationery', 'c3', 'i-buku', 'green']];

    /** @return Collection<int,object{kind:string,d:string,s:?int,v:int,n:int}> */
    public static function rows(CarbonInterface $from, CarbonInterface $to, ?int $place = null, ?int $supplier = null): Collection
    {
        $a = $from->copy()->startOfDay();
        $b = $to->copy()->endOfDay();
        $q = [
            'devices' => Asset::whereDate('bought_on', '>=', $a)->whereDate('bought_on', '<=', $b)->where('price', '>', 0)->when($place, fn ($x) => $x->where('location_id', $place))->selectRaw('date(bought_on) d, supplier_id s, sum(price) v, count(*) n'),
            'repairs' => Repair::where('status', 'done')->whereBetween('done_at', [$a, $b])->where('cost', '>', 0)->when($place, fn ($x) => $x->whereHas('asset', fn ($y) => $y->where('location_id', $place)))->selectRaw('date(done_at) d, supplier_id s, sum(cost) v, count(*) n'),
            'stationery' => StockMove::where('kind', 'receive')->whereBetween('created_at', [$a, $b])->when($place, fn ($x) => $x->where('location_id', $place))->selectRaw('date(created_at) d, supplier_id s, sum(value) v, count(*) n'),
        ];
        // Lesen milik syarikat, bukan milik satu lokasi.
        if (! $place) {
            $q['licences'] = LicenceEvent::join('licences', 'licences.id', '=', 'licence_events.licence_id')->whereIn('licence_events.kind', ['add', 'renew'])->where('licence_events.cost', '>', 0)->whereBetween('licence_events.created_at', [$a, $b])
                ->selectRaw('date(licence_events.created_at) d, licences.supplier_id s, sum(licence_events.cost) v, count(*) n');
        }
        $out = collect();
        foreach ($q as $k => $x) {
            $col = $k === 'licences' ? 'licences.supplier_id' : 'supplier_id';
            foreach ($x->when($supplier, fn ($y) => $y->where($col, $supplier))->groupBy('d', 's')->toBase()->get() as $r) {
                $out->push((object) ['kind' => $k, 'd' => substr($r->d, 0, 10), 's' => $r->s ? (int) $r->s : null, 'v' => (int) $r->v, 'n' => (int) $r->n]);
            }
        }

        return $out;
    }

    /**
     * Lajur carta yang muat: minggu untuk tempoh pendek, bulan, atau tahun untuk tempoh panjang.
     *
     * @return array<string,array{label:string,short:string,by:array<string,int>,sum:int}>
     */
    public static function buckets(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        $by = self::unit($from, $to);
        for ($d = $from->copy()->startOf($by); $d->lte($to); $d = $d->copy()->add(1, $by)) {
            $at = $d->lt($from) ? $from : $d;
            $out[$d->toDateString()] = ['label' => match ($by) {
                'week' => self::week($at, $d->copy()->endOfWeek()->min($to)), 'month' => $d->translatedFormat('M Y'), default => $d->format('Y')
            }, 'short' => match ($by) {
                'week' => $at->translatedFormat('j M'), 'month' => mb_substr($d->translatedFormat('M'), 0, 3), default => $d->format('Y')
            }, 'by' => [], 'sum' => 0];
        }

        return $out;
    }

    private static function week(CarbonInterface $a, CarbonInterface $b): string
    {
        return ($a->isSameDay($b) ? '' : $a->translatedFormat($a->isSameMonth($b) ? 'j' : 'j M').' - ').tarikh($b);
    }

    private static function unit(CarbonInterface $from, CarbonInterface $to): string
    {
        $n = $from->diffInDays($to);

        return $n <= 92 ? 'week' : ($n <= 740 ? 'month' : 'year');
    }

    /** @param iterable<object{kind:string,d:string,v:int}> $rows */
    public static function fill(CarbonInterface $from, CarbonInterface $to, iterable $rows): array
    {
        $out = self::buckets($from, $to);
        $by = self::unit($from, $to);
        foreach ($rows as $r) {
            $k = Carbon::parse($r->d)->startOf($by)->toDateString();
            if (isset($out[$k])) {
                $out[$k]['by'][$r->kind] = ($out[$k]['by'][$r->kind] ?? 0) + $r->v;
                $out[$k]['sum'] += $r->v;
            }
        }

        return $out;
    }
}
