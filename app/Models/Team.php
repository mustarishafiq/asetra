<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['free' => 'boolean', 'trial_ends_on' => 'date', 'paid_until' => 'date', 'blocked_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    protected static function booted(): void
    {
        // Setiap syarikat bermula dengan satu lokasi dan tetapan kelulusan yang boleh diubah.
        static::created(function (self $t) {
            Location::create(['team_id' => $t->id, 'name' => __('Headquarters'), 'kind' => 'hq', 'stocked' => true]);
            foreach (config('asetra.rules') as $k => $r) {
                Rule::create(['team_id' => $t->id, 'kind' => $k, 'on' => true, 'min' => 0, 'steps' => ['admin']]);
            }
        });
    }

    public function brandName(): string
    {
        return $this->brand ?: config('app.name');
    }

    /** free, trial, active, late, ended atau blocked. */
    public function state(): string
    {
        return match (true) {
            (bool) $this->blocked_at => 'blocked',
            $this->free => 'free',
            $this->paid_until && $this->paid_until->gte(today()) => 'active',
            $this->paid_until && $this->paid_until->copy()->addDays(config('asetra.grace_days'))->gte(today()) => 'late',
            ! $this->paid_until && $this->trial_ends_on?->gte(today()) => 'trial',
            default => 'ended',
        };
    }

    /** Baca sahaja selepas percubaan atau bayaran tamat. Data tak pernah ditahan. */
    public function locked(): bool
    {
        return in_array($this->state(), ['ended', 'blocked'], true);
    }

    public function used(string $what): int
    {
        return match ($what) {
            'staff' => User::where('team_id', $this->id)->where('active', true)->count(),
            'assets' => Asset::withoutGlobalScope('team')->where('team_id', $this->id)->where('status', '!=', 'retired')->count(),
            'locations' => Location::withoutGlobalScope('team')->where('team_id', $this->id)->count(),
        };
    }

    /** Baki tempat dalam pakej. Null bermaksud tanpa had. */
    public function room(string $what): ?int
    {
        $max = $this->free ? null : $this->plan?->{$what};

        return $max === null ? null : max(0, $max - $this->used($what));
    }
}
