<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class PayrollRecord extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'overtime_hours' => 0,
        'overtime_pay' => 0,
        'bonus' => 0,
        'deduction' => 0,
    ];

    protected $fillable = [
        'user_id',
        'date',
        'overtime_hours',
        'overtime_pay',
        'bonus',
        'deduction',
        'deduction_risk',
        'note',
        'updated_by',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'overtime_hours' => 'float',
        'overtime_pay' => 'integer',
        'bonus' => 'integer',
        'deduction' => 'integer',
        'deduction_risk' => 'integer',
        'updated_by' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
