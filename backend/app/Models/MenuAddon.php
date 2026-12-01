<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class MenuAddon extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'sort_order' => 0,
    ];

    protected $fillable = [
        'menu_item_id',
        'name',
        'price',
        'sort_order',
    ];

    protected $casts = [
        'menu_item_id' => 'integer',
        'price' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * Menu item yang memiliki addon ini.
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
