<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Licence extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['key' => 'encrypted', 'ends_on' => 'date'];
    }

    protected $hidden = ['key'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LicenceEvent::class);
    }

    public function asks(): HasMany
    {
        return $this->hasMany(Ask::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function scopeSoon(Builder $q, int $days = 30): void
    {
        $q->whereNotNull('ends_on')->whereDate('ends_on', '<=', today()->addDays($days));
    }

    /** Tempat kosong selepas ditolak permohonan yang masih menunggu. */
    public function free(): int
    {
        return max(0, $this->seats - $this->users()->count() - $this->asks()->where('status', 'wait')->count());
    }

    public function mono(): string
    {
        $w = array_values(array_filter(explode(' ', $this->name), fn ($x) => ! in_array(strtolower($x), ['microsoft', 'pro'], true))) ?: [$this->name];

        return is_numeric($w[0]) ? $w[0] : (count($w) > 1 ? mb_strtoupper(mb_substr($w[0], 0, 1).mb_substr($w[1], 0, 1)) : ucfirst(mb_strtolower(mb_substr($w[0], 0, 2))));
    }

    public function maskedKey(): string
    {
        return $this->key ? '•••••-•••••-'.(mb_strlen($this->key) >= 12 ? mb_substr($this->key, -4) : '••••') : '';
    }

    public function badge(): array
    {
        if (! $this->ends_on) {
            return [__('No expiry'), 'grey'];
        }
        $n = hari($this->ends_on);

        return match (true) {
            $n < 0 => [trans_choice('{1} Expired 1 day ago|[2,*] Expired :n days ago', -$n, ['n' => -$n]), 'red'],
            $n === 0 => [__('Expires today'), 'red'],
            $n <= 30 => [trans_choice('{1} Expires in 1 day|[2,*] Expires in :n days', $n, ['n' => $n]), 'amber'],
            default => [__('Until :date', ['date' => tarikh($this->ends_on)]), 'green'],
        };
    }

    public function log(string $kind, ?User $who = null): void
    {
        $this->events()->create(['team_id' => $this->team_id, 'kind' => $kind, 'user_id' => $who?->id, 'by_id' => auth()->id(), 'cost' => in_array($kind, ['add', 'renew'], true) ? $this->cost : null]);
    }
}
