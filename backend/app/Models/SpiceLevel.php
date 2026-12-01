<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use MongoDB\Laravel\Eloquent\Model;

class SpiceLevel extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'sort_order' => 0,
    ];

    protected $fillable = [
        'name',
        'level',
        'sort_order',
    ];

    protected $casts = [
        'level' => 'integer',
        'sort_order' => 'integer',
    ];
}
