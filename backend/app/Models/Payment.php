<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class Payment extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'method' => 'qris',
        'status' => 'pending',
    ];

    protected $fillable = [
        'order_id',
        'method',
        'payment_code',
        'qr_data',
        'amount',
        'status',
        'expires_at',
        'paid_at',
        'snap_token',
        'redirect_url',
        'midtrans_order_id',
        'transaction_id',
        'payment_type',
        'fraud_status',
        'midtrans_response',
        'va_number',
        'va_bank',
        'shift_id',
        'processed_by',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'shift_id' => 'integer',
        'processed_by' => 'integer',
        'amount' => 'integer',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'midtrans_response' => 'array',
    ];

    /**
     * Metode pembayaran yang tersedia.
     */
    const METHODS = ['qris', 'bank_transfer', 'e_wallet', 'midtrans', 'cashier'];

    /**
     * Status pembayaran yang valid.
     */
    const STATUSES = ['pending', 'paid', 'failed', 'expired', 'cancelled'];

    /**
     * Pesanan yang terkait dengan pembayaran ini.
     */
    protected static function booted(): void
    {
        // Satu titik untuk semua jalur pelunasan (kasir, simulasi, webhook &
        // sinkronisasi Midtrans): penjualan dicatat ke shift yang sedang aktif.
        // Tanpa shift aktif, shift_id tetap null = "Di luar shift".
        static::saving(function (Payment $payment) {
            if (!$payment->isDirty('status')) {
                return;
            }

            if ($payment->status === 'paid') {
                if (!$payment->isDirty('paid_at') || !$payment->paid_at) {
                    $payment->paid_at = now();
                }
                $payment->shift_id = Shift::current()?->id;
                $payment->processed_by = auth('api')->id();
            } elseif ($payment->getOriginal('status') === 'paid') {
                // Koreksi lunas -> batal/gagal: lepas dari shift agar bila dilunasi
                // lagi, tercatat ke shift saat itu. Snapshot shift yang sudah
                // ditutup tidak berubah.
                $payment->shift_id = null;
                $payment->processed_by = null;
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Cek apakah pembayaran sudah kedaluwarsa.
     */
    public function isExpired(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return true;
        }

        return false;
    }

    /**
     * Cek apakah pembayaran sudah lunas.
     */
    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
