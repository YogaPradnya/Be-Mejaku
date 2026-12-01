<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class MenuPortion extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'surcharge' => 0,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'menu_item_id',
        'name',
        'surcharge',
        'sort_order',
    ];

    protected $casts = [
        'menu_item_id' => 'integer',
        'surcharge' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * Menu item yang memiliki porsi ini.
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
