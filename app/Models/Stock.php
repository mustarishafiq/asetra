<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stock extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function free(): int
    {
        return max(0, $this->qty - $this->held);
    }

    public function isLow(): bool
    {
        return $this->item->min > 0 && $this->free() <= $this->item->min;
    }

    /** Barang aktif yang bakinya di bawah paras minimum. */
    public function scopeLow(Builder $q): void
    {
        $q->whereHas('item', fn ($i) => $i->where('active', true)->where('min', '>', 0)->whereRaw('stocks.qty <= items.min + stocks.held'));
    }

    public function want(): int
    {
        return max(1, max($this->item->max, $this->item->min) - $this->free());
    }

    public function percent(): int
    {
        return (int) min(100, round($this->free() / max(1, $this->item->max ?: $this->item->min ?: $this->free() ?: 1) * 100));
    }
}
