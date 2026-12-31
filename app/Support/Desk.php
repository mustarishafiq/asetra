<?php

namespace App\Support;

use App\Models\Ask;
use App\Models\Asset;
use App\Models\Item;
use App\Models\Licence;
use App\Models\Location;
use App\Models\Rule;
use App\Models\Stock;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua permohonan lalu di sini: peranti, lesen, alat tulis dan pindahan stok.
 * Barang ditahan semasa menunggu, supaya dua orang tak dapat barang yang sama.
 */
class Desk
{
    // ---------- hantar permohonan ----------

    public static function device(Asset $asset, User $for, ?CarbonInterface $due): Ask
    {
        return DB::transaction(function () use ($asset, $for, $due) {
            $a = Asset::ready()->whereKey($asset->id)->lockForUpdate()->first() ?? self::no('asset', __('This device is no longer available.'));
            $ask = self::open('device', $for, $a->price, ['asset_id' => $a->id, 'location_id' => $a->location_id, 'due_on' => $due]);
            $a->update(['status' => 'pending']);

            return self::start($ask);
        });
    }

    public static function licence(Licence $licence, User $for): Ask
    {
        return DB::transaction(function () use ($licence, $for) {
            $l = Licence::whereKey($licence->id)->lockForUpdate()->firstOrFail();
            $l->users()->whereKey($for->id)->exists() && self::no('user_id', __(':who already has this licence.', ['who' => $for->name]));
            $l->asks()->where('status', 'wait')->where('user_id', $for->id)->exists() && self::no('user_id', __('There is already a request for :who.', ['who' => $for->name]));
            $l->free() < 1 && self::no('user_id', __('No free seats on this licence.'));

            return self::start(self::open('licence', $for, (int) round($l->cost / max(1, $l->seats)), ['licence_id' => $l->id]));
        });
    }

    /** @param array<int,int> $want nombor barang => kuantiti */
    public static function stationery(Location $from, User $for, array $want, ?Location $to = null): Ask
    {
        return DB::transaction(function () use ($from, $for, $want, $to) {
            $want = array_filter(array_map('intval', $want), fn ($n) => $n > 0);
            $want || self::no('items', __('Pick at least one item.'));
            $items = Item::where('active', true)->findMany(array_keys($want))->keyBy('id');
            $rows = Stock::where('location_id', $from->id)->whereIn('item_id', $items->keys())->orderBy('id')->lockForUpdate()->get()->keyBy('item_id');
            $total = 0;
            foreach ($want as $id => $n) {
                $i = $items[$id] ?? self::no('items', __('An item is no longer in the list. Refresh the page.'));
                $left = ($rows[$id] ?? null)?->free() ?? 0;
                $n > $left && self::no('items', __('Only :n of :item left at :place.', ['n' => $i->count($left), 'item' => $i->name, 'place' => $from->name]));
                $total += $n * $i->price;
            }
            $ask = self::open($to ? 'move' : 'stationery', $for, $total, ['location_id' => $from->id, 'to_id' => $to?->id]);
            foreach ($want as $id => $n) {
                $ask->lines()->create(['item_id' => $id, 'qty' => $n, 'price' => $items[$id]->price]);
                $rows[$id]->increment('held', $n);
            }

            return self::start($ask);
        });
    }

    private static function open(string $kind, User $for, int $total, array $more): Ask
    {
        $r = Rule::where('kind', $kind)->first();
        $steps = $r?->on && $total >= $r->min ? $r->steps : [];

        return Ask::create($more + ['kind' => $kind, 'user_id' => $for->id, 'by_id' => auth()->id(), 'total' => $total, 'steps' => array_map(fn ($s) => ['role' => $s], array_values($steps))]);
    }

    private static function start(Ask $ask): Ask
    {
        $ask->load(['user', 'asset', 'licence', 'location', 'to', 'lines.item']);
        if (! $ask->steps) {
            self::finish($ask);
        } else {
            DB::afterCommit(fn () => Post::waiting($ask));
        }

        return $ask;
    }

    /** Peringkat yang perlu dilalui untuk jumlah ini. Kosong bermaksud terus diserah. */
    public static function steps(string $kind, int $total): array
    {
        $r = Rule::where('kind', $kind)->first();

        return $r?->on && $total >= $r->min ? $r->steps : [];
    }

    // ---------- siapa boleh lulus ----------

    /** @return Collection<int,User> semua pelulus aktif dalam syarikat ini, dibaca sekali sahaja */
    private static function pool(): Collection
    {
        return once(fn () => User::ours()->where('active', true)->where('role', '!=', 'staff')->get());
    }

    /**
     * Orang yang boleh meluluskan peringkat semasa. Pemohon tak boleh meluluskan permohonan sendiri.
     * Kalau tiada orang untuk peranan itu, admin IT ambil alih supaya permohonan tak tersangkut.
     *
     * @return Collection<int,User>
     */
    public static function approvers(Ask $ask): Collection
    {
        $role = $ask->steps[$ask->step]['role'] ?? null;
        $all = self::pool();
        $who = $all->where('role', $role)->where('id', '!=', $ask->user_id)->filter(fn ($u) => match ($role) {
            'hod' => $u->department !== null && $u->department === $ask->user->department,
            'branch' => $u->location_id !== null && $u->location_id === ($ask->location_id ?? $ask->user->location_id),
            default => true,
        });
        if ($who->isEmpty()) {
            $who = $all->where('role', 'admin')->where('id', '!=', $ask->user_id);
        }

        // Syarikat yang hanya ada seorang admin.
        return ($who->isEmpty() ? $all->where('role', 'admin') : $who)->values();
    }

    public static function mayDecide(User $u, Ask $ask): bool
    {
        return $ask->status === 'wait' && self::approvers($ask)->contains('id', $u->id);
    }

    /** @return Collection<int,Ask> permohonan yang menunggu orang ini, paling lama dahulu */
    public static function mine(User $u): Collection
    {
        return $u->role === 'staff' ? collect() : once(fn () => Ask::where('status', 'wait')->with('user')->oldest('id')->get()->filter(fn ($a) => self::mayDecide($u, $a))->values());
    }

    // ---------- keputusan ----------

    public static function approve(Ask $ask, User $by): void
    {
        DB::transaction(function () use ($ask, $by) {
            $ask = self::lock($ask, $by);
            $s = $ask->steps;
            $s[$ask->step] += ['by' => $by->id, 'name' => $by->name, 'at' => now()->toIso8601String()];
            $ask->update(['steps' => $s, 'step' => $ask->step + 1]);
            $ask->step >= count($s) ? self::finish($ask) : DB::afterCommit(fn () => Post::waiting($ask));
        });
    }

    public static function reject(Ask $ask, User $by, ?string $why): void
    {
        DB::transaction(function () use ($ask, $by, $why) {
            $ask = self::lock($ask, $by);
            $s = $ask->steps;
            $s[$ask->step] += ['no' => true, 'by' => $by->id, 'name' => $by->name, 'at' => now()->toIso8601String()];
            $ask->update(['steps' => $s, 'status' => 'no', 'why' => $why, 'closed_at' => now()]);
            self::release($ask);
            DB::afterCommit(fn () => Post::decided($ask));
        });
    }

    public static function cancel(Ask $ask): void
    {
        DB::transaction(function () use ($ask) {
            $ask = Ask::whereKey($ask->id)->where('status', 'wait')->lockForUpdate()->with('lines')->first() ?? self::no('ask', __('This request was already decided.'));
            $ask->update(['status' => 'off', 'closed_at' => now()]);
            self::release($ask);
        });
    }

    private static function lock(Ask $ask, User $by): Ask
    {
        $a = Ask::whereKey($ask->id)->lockForUpdate()->with(['user', 'asset', 'licence', 'location', 'to', 'lines.item'])->firstOrFail();
        $a->status === 'wait' || self::no('ask', __('This request was already decided.'));
        // Halaman lama tak boleh meluluskan peringkat seterusnya secara tak sengaja.
        self::mayDecide($by, $a) && $a->step === $ask->step || self::no('ask', __('This request is not waiting for you.'));

        return $a;
    }

    /** Pulangkan barang yang ditahan. */
    private static function release(Ask $ask): void
    {
        $ask->asset_id && Asset::whereKey($ask->asset_id)->where('status', 'pending')->update(['status' => 'free']);
        foreach ($ask->lines as $l) {
            Stock::where('location_id', $ask->location_id)->where('item_id', $l->item_id)->decrement('held', $l->qty);
        }
    }

    /** Semua peringkat lulus: serahkan. */
    private static function finish(Ask $ask): void
    {
        $ask->update(['status' => 'yes', 'closed_at' => now()]);
        if ($ask->kind === 'device') {
            $a = Asset::whereKey($ask->asset_id)->lockForUpdate()->firstOrFail();
            // Tempoh pinjam dikira dari hari diserah, bukan hari diminta.
            $due = $ask->due_on && $ask->due_on->lt(today()) ? today()->addDays(max(1, (int) $ask->created_at->startOfDay()->diffInDays($ask->due_on))) : $ask->due_on;
            $a->update(['status' => 'used', 'user_id' => $ask->user_id, 'lent_on' => today(), 'due_on' => $due]);
            $a->log('give', $ask->user);
        } elseif ($ask->kind === 'licence') {
            $ask->licence->users()->syncWithoutDetaching([$ask->user_id]);
            $ask->licence->log('give', $ask->user);
        } else {
            foreach ($ask->lines as $l) {
                StockDesk::take($l->item, $ask->location, $l->qty, $ask->user, $ask->to);
            }
        }
        $ask->wasRecentlyCreated || DB::afterCommit(fn () => Post::decided($ask));
    }

    public static function no(string $field, string $why): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }
}
