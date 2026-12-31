<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu cubaan bayar: open, paid atau closed. */
class Pay extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['failed_at' => 'datetime', 'checked_at' => 'datetime', 'paid_at' => 'datetime', 'solved_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PayLink::class, 'pay_link_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeTrouble(Builder $q): void
    {
        $q->whereNotNull('problem')->whereNull('solved_at');
    }

    public function why(): string
    {
        return match ($this->problem) {
            'twice' => __('Paid twice. Refund one of them.'),
            'amount' => __('The amount does not match the invoice.'),
            'test' => __('This was a test payment. No money came in.'),
            default => '',
        };
    }
}
