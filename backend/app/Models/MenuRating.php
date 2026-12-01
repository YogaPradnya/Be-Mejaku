<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class MenuRating extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'customer_name' => 'Pelanggan',
    ];

    protected $fillable = [
        'menu_item_id',
        'order_id',
        'customer_name',
        'rating',
        'review',
    ];

    protected $casts = [
        'menu_item_id' => 'integer',
        'order_id' => 'integer',
        'rating' => 'integer',
    ];

    /**
     * Menu item yang diulas.
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /**
     * Pesanan terkait (jika ada).
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
