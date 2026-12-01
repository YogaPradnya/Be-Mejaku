<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;

class OrderItem extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'quantity' => 1,
    ];

    protected $fillable = [
        'order_id',
        'menu_item_id',
        'menu_portion_id',
        'spice_level_id',
        'quantity',
        'unit_price',
        'line_total',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'menu_item_id' => 'integer',
        'menu_portion_id' => 'integer',
        'spice_level_id' => 'integer',
        'quantity' => 'integer',
        'unit_price' => 'integer',
        'line_total' => 'integer',
    ];

    /**
     * Pesanan yang memiliki item ini.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Menu item yang dipesan.
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /**
     * Porsi yang dipilih.
     */
    public function portion(): BelongsTo
    {
        return $this->belongsTo(MenuPortion::class, 'menu_portion_id');
    }

    /**
     * Tingkat pedas yang dipilih.
     */
    public function spiceLevel(): BelongsTo
    {
        return $this->belongsTo(SpiceLevel::class);
    }

    /**
     * Addon yang dipilih untuk item ini.
     */
    public function addons(): HasMany
    {
        return $this->hasMany(OrderItemAddon::class);
    }
}
