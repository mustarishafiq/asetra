<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMove extends Model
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_id');
    }

    public function text(): string
    {
        return match ($this->kind) {
            'take' => __('Taken by :who', ['who' => $this->user?->name ?? __('someone')]), 'in' => __('Moved in'), 'out' => __('Moved out'),
            'receive' => __('Stock received'), 'count' => __('Count corrected'), default => $this->kind,
        };
    }
}
