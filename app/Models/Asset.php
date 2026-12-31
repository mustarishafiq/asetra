<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Asset extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bought_on' => 'date', 'warranty_on' => 'date', 'lent_on' => 'date', 'due_on' => 'date'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AssetEvent::class);
    }

    public function repairs(): HasMany
    {
        return $this->hasMany(Repair::class);
    }

    public function repair(): HasOne
    {
        return $this->hasOne(Repair::class)->where('status', '!=', 'done')->latestOfMany();
    }

    protected static function booted(): void
    {
        static::creating(fn (self $a) => $a->code ??= Str::lower(Str::random(12)));
    }

    public function scopeAlive(Builder $q): void
    {
        $q->where('status', '!=', 'retired');
    }

    public function scopeLate(Builder $q): void
    {
        $q->where('status', 'used')->whereNotNull('due_on')->whereDate('due_on', '<', today());
    }

    /** Boleh diserah kepada orang sekarang. */
    public function scopeReady(Builder $q): void
    {
        $q->where('status', 'free')->whereDoesntHave('repairs', fn ($r) => $r->where('status', '!=', 'done'));
    }

    public function isLate(): bool
    {
        return $this->status === 'used' && $this->due_on?->lt(today());
    }

    /** Nilai selepas susut nilai garis lurus, dalam sen. */
    public function value(): int
    {
        if (! $this->bought_on || ! $this->life) {
            return $this->price;
        }

        return (int) round($this->price * max(0, 1 - $this->bought_on->diffInMonths(today()) / ($this->life * 12)));
    }

    public function yearsLeft(): int
    {
        return $this->bought_on ? max(0, (int) ceil($this->life - $this->bought_on->diffInMonths(today()) / 12)) : $this->life;
    }

    public function group(): string
    {
        return config("asetra.kinds.$this->kind.1", 'office');
    }

    /** Ayat dan warna untuk label status. */
    public function badge(): array
    {
        return $this->isLate() ? [__('Overdue'), 'red'] : match ($this->status) {
            'free' => [__('Available'), 'green'], 'pending' => [__('Pending approval'), 'violet'], 'used' => [__('In use'), 'blue'],
            'repair' => [__('In repair'), 'amber'], default => [__('Retired'), 'grey'],
        };
    }

    public function dueText(): string
    {
        $n = $this->due_on ? hari($this->due_on) : null;

        return $n === null ? __('Permanent') : ($n < 0 ? trans_choice('{1} 1 day late|[2,*] :n days late', -$n, ['n' => -$n]) : ($n === 0 ? __('Due today') : trans_choice('{1} 1 day left|[2,*] :n days left', $n, ['n' => $n])));
    }

    public function log(string $kind, ?User $who = null, ?string $note = null): void
    {
        $this->events()->create(['team_id' => $this->team_id, 'kind' => $kind, 'user_id' => $who?->id, 'by_id' => auth()->id(), 'note' => $note]);
    }

    /** Nombor seterusnya untuk satu awalan: PC-0012. */
    public static function nextTag(string $kind, int $skip = 0): string
    {
        $p = config("asetra.kinds.$kind.2", 'AS');
        $n = static::where('tag', 'like', "$p-%")->pluck('tag')->map(fn ($t) => (int) substr($t, strlen($p) + 1))->max() ?? 0;

        return sprintf('%s-%04d', $p, $n + 1 + $skip);
    }
}
