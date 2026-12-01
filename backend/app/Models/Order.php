<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use MongoDB\Laravel\Eloquent\Model;

class Order extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'discount' => 0,
        'delivery_type' => 'dine_in',
        'payment_status' => 'pending',
        'preparation_status' => 'received',
    ];

    protected $fillable = [
        'order_number',
        'table_id',
        'customer_name',
        'notes',
        'subtotal',
        'service_fee',
        'tax',
        'discount',
        'total',
        'promo_code',
        'delivery_type',
        'payment_status',
        'preparation_status',
        'idempotency_key',
    ];

    protected $casts = [
        'table_id' => 'integer',
        'subtotal' => 'integer',
        'service_fee' => 'integer',
        'tax' => 'integer',
        'discount' => 'integer',
        'total' => 'integer',
    ];

    /**
     * Status pembayaran yang valid.
     */
    const TYPE_DINE_IN = 'dine_in';

    const TYPE_TAKE_AWAY = 'take_away';

    /** Kode "meja" pada QR Take Away (/pesan/TAKEAWAY). */
    const TAKE_AWAY_CODE = 'TAKEAWAY';

    const PAYMENT_STATUSES = ['pending', 'checking', 'paid', 'failed', 'expired', 'cancelled'];

    /**
     * Status penyiapan yang valid.
     */
    const PREPARATION_STATUSES = ['received', 'preparing', 'ready', 'completed'];

    /**
     * Meja tempat pesanan ini.
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    /**
     * Item-item dalam pesanan ini.
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Data pembayaran pesanan ini (yang terbaru bila ada lebih dari satu).
     */
    public function payment(): HasOne
    {
        // latestOfMany() butuh subquery SQL; urutan menurun membuat eager load
        // maupun lazy load mengambil payment terbaru.
        return $this->hasOne(Payment::class)->orderByDesc('id');
    }

    /**
     * Cek apakah pesanan sudah dibayar.
     */
    public function isTakeAway(): bool
    {
        return $this->delivery_type === self::TYPE_TAKE_AWAY;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    /**
     * Cek apakah pesanan sudah selesai disiapkan.
     */
    public function isCompleted(): bool
    {
        return $this->preparation_status === 'completed';
    }
}
