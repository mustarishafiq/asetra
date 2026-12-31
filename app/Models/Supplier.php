<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\Desk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class Supplier extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['kinds' => '[]'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'active' => 'boolean'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function licences(): HasMany
    {
        return $this->hasMany(Licence::class);
    }

    public function repairs(): HasMany
    {
        return $this->hasMany(Repair::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(StockMove::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function scopeSeek(Builder $q, string $s): void
    {
        $s === '' || $q->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [seperti($s)])->orWhereRaw("person like ? escape '!'", [seperti($s)])->orWhereRaw("phone like ? escape '!'", [seperti($s)])->orWhereRaw("email like ? escape '!'", [seperti($s)]));
    }

    public function used(): bool
    {
        return $this->assets()->exists() || $this->licences()->exists() || $this->repairs()->exists() || $this->moves()->exists() || $this->items()->exists();
    }

    public function mono(): string
    {
        $w = array_values(array_filter(preg_split('/\s+/', trim($this->name)), fn ($x) => preg_match('/[\pL\pN]/u', $x))) ?: ['?'];

        return mb_strtoupper(mb_substr($w[0], 0, 1).(isset($w[1]) ? mb_substr($w[1], 0, 1) : mb_substr($w[0], 1, 1)));
    }

    public function sub(): string
    {
        return implode(', ', array_filter([$this->person, $this->phone])) ?: $this->does();
    }

    public function does(): string
    {
        return implode(', ', array_map(fn ($k) => __(config("asetra.supplies.$k.0")), $this->kinds));
    }

    /** Pembekal daripada borang. Nama yang belum ada terus direkod, supaya tak perlu keluar dari borang. */
    public static function from(Request $r, string $kind): ?int
    {
        $d = $r->validate(['supplier_id' => 'nullable|integer', 'supplier_name' => 'nullable|string|max:80']);
        if (! empty($d['supplier_id'])) {
            $s = static::find($d['supplier_id']) ?? Desk::no('supplier_id', __('Choose a supplier from the list.'));
            in_array($kind, $s->kinds, true) || $s->update(['kinds' => [...$s->kinds, $kind]]);

            return $s->id;
        }

        return static::named($d['supplier_name'] ?? '', $kind)?->id;
    }

    public static function named(string $name, string $kind): ?self
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            return null;
        }
        $s = static::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? static::create(['name' => $name, 'kinds' => [$kind]]);
        in_array($kind, $s->kinds, true) || $s->update(['kinds' => [...$s->kinds, $kind]]);

        return $s;
    }
}
