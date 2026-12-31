<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ask extends Model
{
    // Mesti ada sebelum disimpan: pelulus pertama dicari terus selepas permohonan dibuat.
    protected $attributes = ['status' => 'wait', 'step' => 0];

    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'due_on' => 'date', 'nudged_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function licence(): BelongsTo
    {
        return $this->belongsTo(Licence::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AskLine::class);
    }

    public function title(): string
    {
        $l = $this->lines->first();

        return match ($this->kind) {
            'device' => $this->asset?->name ?? '', 'licence' => $this->licence?->name ?? '',
            default => ($l?->item->name ?? '').($this->lines->count() > 1 ? ' '.__('and :n more', ['n' => $this->lines->count() - 1]) : ''),
        };
    }

    public function sub(): string
    {
        return match ($this->kind) {
            'device' => $this->asset?->tag.', '.rm($this->total), 'licence' => rm($this->total).' '.__('a year'),
            'move' => __(':from to :to', ['from' => $this->location?->name, 'to' => $this->to?->name]), default => rm($this->total).', '.$this->location?->name,
        };
    }

    public function wish(): string
    {
        $n = $this->due_on ? max(1, (int) $this->created_at->copy()->startOfDay()->diffInDays($this->due_on)) : 0;

        return match ($this->kind) {
            'device' => $n ? trans_choice('{1} Wants to borrow for 1 day|[2,*] Wants to borrow for :n days', $n, ['n' => $n]) : __('Wants to keep it'),
            'licence' => __('Wants to use it'), 'move' => __('Wants to move stock'),
            default => trans_choice('{1} Wants 1 type of stationery|[2,*] Wants :n types of stationery', $this->lines->count(), ['n' => $this->lines->count()]),
        };
    }

    public function art(): string
    {
        return $this->kind === 'device' ? 'i-'.$this->asset?->kind : ($this->kind === 'licence' ? 'i-lesen' : 'i-'.($this->lines->first()?->item->pic ?? 'kotak'));
    }

    public function stateText(): array
    {
        return match ($this->status) {
            'yes' => [__('Approved'), 'green'], 'no' => [__('Rejected'), 'red'], 'off' => [__('Cancelled'), 'grey'], default => [__('Waiting'), 'violet'],
        };
    }
}
