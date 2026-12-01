<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Shift kasir. Hanya satu shift berstatus `open` dalam satu waktu (dijaga
 * index unik parsial di collection `shifts`). Ringkasan penjualan disimpan
 * sebagai snapshot saat shift ditutup.
 */
class Shift extends Model
{
    use HasIncrementingId;

    const STATUS_OPEN = 'open';

    const STATUS_CLOSED = 'closed';

    protected $attributes = [
        'status' => self::STATUS_OPEN,
        'opening_cash' => 0,
    ];

    protected $fillable = [
        'user_id',
        'user_name',
        'status',
        'opened_at',
        'closed_at',
        'closed_by',
        'opening_cash',
        'closing_cash',
        'expected_cash',
        'cash_difference',
        'total_sales',
        'transaction_count',
        'sales_by_method',
        'opening_note',
        'closing_note',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'closed_by' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'integer',
        'closing_cash' => 'integer',
        'expected_cash' => 'integer',
        'cash_difference' => 'integer',
        'total_sales' => 'integer',
        'transaction_count' => 'integer',
        'sales_by_method' => 'array',
    ];

    public static function current(): ?self
    {
        return static::where('status', self::STATUS_OPEN)->first();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
