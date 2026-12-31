<?php

namespace App\Support;

use App\Models\Item;
use App\Models\Location;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Satu-satunya tempat stok berubah, supaya setiap perubahan ada rekod. */
class StockDesk
{
    private static function row(Item $i, Location $l): Stock
    {
        Stock::firstOrCreate(['item_id' => $i->id, 'location_id' => $l->id]);

        return Stock::where('item_id', $i->id)->where('location_id', $l->id)->lockForUpdate()->firstOrFail();
    }

    private static function note(Stock $s, Item $i, string $kind, int $qty, ?User $who = null, ?int $from = null): void
    {
        StockMove::create(['item_id' => $s->item_id, 'location_id' => $s->location_id, 'user_id' => $who?->id, 'by_id' => auth()->id(), 'kind' => $kind, 'qty' => $qty, 'left' => $s->qty, 'value' => abs($qty) * $i->price, 'department' => $kind === 'take' ? $who?->department : null, 'supplier_id' => $from]);
    }

    /** Barang yang ditahan keluar dari stor, atau sampai di cawangan lain. Dipanggil dalam transaksi. */
    public static function take(Item $i, Location $from, int $n, User $who, ?Location $to): void
    {
        $s = self::row($i, $from);
        $n > $s->qty && Desk::no('ask', __('Only :n of :item left at :place.', ['n' => $i->count($s->qty), 'item' => $i->name, 'place' => $from->name]));
        $s->update(['qty' => $s->qty - $n, 'held' => max(0, $s->held - $n)]);
        self::note($s, $i, $to ? 'out' : 'take', -$n, $who);
        if ($to) {
            $t = self::row($i, $to);
            $t->update(['qty' => $t->qty + $n]);
            self::note($t, $i, 'in', $n, $who);
        }
    }

    /** Stok permulaan direkod sebagai 'open' supaya tak dikira sebagai belian baharu. */
    public static function receive(Item $i, Location $l, int $n, ?int $supplier = null, string $kind = 'receive'): void
    {
        DB::transaction(function () use ($i, $l, $n, $supplier, $kind) {
            $s = self::row($i, $l);
            $s->update(['qty' => $s->qty + $n]);
            self::note($s, $i, $kind, $n, from: $supplier);
        });
    }

    public static function count(Item $i, Location $l, int $n): void
    {
        DB::transaction(function () use ($i, $l, $n) {
            $s = self::row($i, $l);
            $n < $s->held && Desk::no('qty', __(':n are reserved for requests that are waiting. Decide those first.', ['n' => $i->count($s->held)]));
            $d = $n - $s->qty;
            if ($d) {
                $s->update(['qty' => $n]);
                self::note($s, $i, 'count', $d);
            }
        });
    }
}
