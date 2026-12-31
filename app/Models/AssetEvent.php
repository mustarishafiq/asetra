<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetEvent extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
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
        $who = $this->user?->name ?? __('someone');

        return match ($this->kind) {
            'add' => __('Device added'), 'give' => __('Handed to :who', ['who' => $who]), 'back' => __('Returned by :who', ['who' => $who]), 'move' => __('Moved to :place', ['place' => $this->note]),
            'fault' => __('Problem reported: :note', ['note' => $this->note]), 'repair' => __('Sent for repair'), 'fixed' => __('Repair done'), 'extend' => __('Return date changed to :date', ['date' => $this->note]),
            'edit' => __('Details changed'), 'retire' => __('Retired'), 'revive' => __('Back in service'), default => $this->kind,
        };
    }

    public function icon(): string
    {
        return ['add' => 'plus', 'give' => 'out', 'back' => 'in', 'move' => 'pin', 'fault' => 'alert', 'repair' => 'wrench', 'fixed' => 'check', 'extend' => 'clock', 'edit' => 'pen', 'retire' => 'ban', 'revive' => 'renew'][$this->kind] ?? 'clock';
    }
}
