<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stocked' => 'boolean'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    protected static function booted(): void
    {
        // Lokasi yang simpan alat tulis dapat rak kosong untuk setiap barang.
        static::saved(function (self $l) {
            if ($l->stocked && ($l->wasRecentlyCreated || $l->wasChanged('stocked'))) {
                foreach (Item::withoutGlobalScope('team')->where('team_id', $l->team_id)->pluck('id') as $i) {
                    Stock::withoutGlobalScope('team')->firstOrCreate(['item_id' => $i, 'location_id' => $l->id], ['team_id' => $l->team_id]);
                }
            }
        });
    }

    public function art(): string
    {
        return config("asetra.places.$this->kind.1", 'b-caw0');
    }

    public function tint(): string
    {
        return config("asetra.places.$this->kind.2", 'green');
    }
}
