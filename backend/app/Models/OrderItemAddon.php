<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class OrderItemAddon extends Model
{
    use HasIncrementingId;

    protected $fillable = [
        'order_item_id',
        'menu_addon_id',
        'addon_name',
        'addon_price',
    ];

    protected $casts = [
        'order_item_id' => 'integer',
        'menu_addon_id' => 'integer',
        'addon_price' => 'integer',
    ];

    /**
     * Order item yang memiliki addon ini.
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * Referensi ke menu addon asli.
     */
    public function menuAddon(): BelongsTo
    {
        return $this->belongsTo(MenuAddon::class);
    }
}
