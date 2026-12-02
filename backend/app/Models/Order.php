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
        'shift_id',
        'carried_over_from',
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
        'cancelled_at',
        'cancelled_by',
        'cancelled_by_name',
        'cancel_reason',
    ];

    protected $casts = [
        'table_id' => 'integer',
        'shift_id' => 'integer',
        'carried_over_from' => 'integer',
        'cancelled_by' => 'integer',
        'cancelled_at' => 'datetime',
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
    /**
     * Pesanan yang masih perlu ditangani (belum lunas, atau lunas tapi belum
     * selesai disiapkan) — diteruskan ke shift berikutnya saat shift ganti.
     */
    public function scopeUnfinished($query)
    {
        return $query
            ->whereNotIn('payment_status', ['cancelled', 'failed', 'expired'])
            ->where(fn ($q) => $q
                ->where('payment_status', '!=', 'paid')
                ->orWhere('preparation_status', '!=', 'completed'));
    }

    /**
     * Batasi pesanan yang terlihat user: admin semua, karyawan hanya pesanan
     * shift aktifnya sendiri.
     */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->isAdmin()) {
            return $query;
        }

        $shift = Shift::current();

        return $query->where('shift_id', $shift && $shift->user_id === $user->id ? $shift->id : -1);
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $shift = Shift::current();

        return $shift && $shift->user_id === $user->id && $this->shift_id === $shift->id;
    }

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
