<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Kas masuk/keluar laci di luar penjualan selama shift (mis. tambah uang
 * kembalian, beli es batu). Ikut dihitung di kas seharusnya saat tutup shift.
 */
class CashMovement extends Model
{
    use HasIncrementingId;

    const TYPE_IN = 'in';

    const TYPE_OUT = 'out';

    protected $fillable = [
        'shift_id',
        'user_id',
        'user_name',
        'type',
        'amount',
        'reason',
    ];

    protected $casts = [
        'shift_id' => 'integer',
        'user_id' => 'integer',
        'amount' => 'integer',
    ];

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
