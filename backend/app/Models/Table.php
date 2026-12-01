<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;

class Table extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'code',
        'floor',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Pesanan yang terkait dengan meja ini.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
