<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    protected static function booted(): void
    {
        static::created(function (self $i) {
            foreach (Location::withoutGlobalScope('team')->where('team_id', $i->team_id)->where('stocked', true)->pluck('id') as $l) {
                Stock::withoutGlobalScope('team')->firstOrCreate(['item_id' => $i->id, 'location_id' => $l], ['team_id' => $i->team_id]);
            }
        });
    }

    /** 3 reams, 1 ream. Nama unit diterjemah. */
    public function count(int $n): string
    {
        return number_format($n).' '.$this->unitName($n);
    }

    public function unitName(int $n = 2): string
    {
        return trans_choice("unit.$this->unit", $n);
    }
}
