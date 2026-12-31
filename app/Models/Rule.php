<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

class Rule extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on' => 'boolean', 'steps' => 'array'];
    }
}
