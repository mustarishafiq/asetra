<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'due_on' => 'date', 'paid_at' => 'datetime', 'nudged_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function pays(): HasMany
    {
        return $this->hasMany(Pay::class);
    }

    /** paid, late atau open. */
    public function state(): string
    {
        return $this->paid_at ? 'paid' : ($this->due_on->lt(today()) ? 'late' : 'open');
    }

    public function badge(): array
    {
        return ['paid' => [__('Paid'), 'green'], 'late' => [__('Overdue'), 'red'], 'open' => [__('Unpaid'), 'amber']][$this->state()];
    }
}
