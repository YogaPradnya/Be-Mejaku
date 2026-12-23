<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

class SalaryProfile extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'base_salary' => 0,
        'insurance_amount' => 0,
        'overtime_rate' => 0,
        'deduction_risk' => 0,
    ];

    protected $fillable = [
        'user_id',
        'base_salary',
        'insurance_amount',
        'overtime_rate',
        'deduction_risk',
        'note',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'base_salary' => 'integer',
        'insurance_amount' => 'integer',
        'overtime_rate' => 'integer',
        'deduction_risk' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
