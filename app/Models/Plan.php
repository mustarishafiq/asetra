<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $guarded = ['id'];

    /** Harga untuk satu tempoh, dalam sen. */
    public function price(string $cycle): int
    {
        return $cycle === 'year' ? $this->year : $this->month;
    }

    /** Ayat had untuk kad pakej. */
    public function limits(): array
    {
        return [
            $this->staff ? __('Up to :n staff', ['n' => number_format($this->staff)]) : __('Unlimited staff'),
            $this->assets ? __('Up to :n assets', ['n' => number_format($this->assets)]) : __('Unlimited assets'),
            $this->locations ? __('Up to :n locations', ['n' => number_format($this->locations)]) : __('Unlimited locations'),
        ];
    }
}
