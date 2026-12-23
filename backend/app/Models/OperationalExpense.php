<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use MongoDB\Laravel\Eloquent\Model;

class OperationalExpense extends Model
{
    use HasIncrementingId;

    public const CATEGORIES = ['bahan', 'utilitas', 'kemasan', 'kebersihan', 'lainnya'];

    public const CATEGORY_LABELS = [
        'bahan' => 'Bahan baku',
        'utilitas' => 'Utilitas',
        'kemasan' => 'Kemasan',
        'kebersihan' => 'Kebersihan',
        'lainnya' => 'Lainnya',
    ];

    protected $fillable = [
        'date',
        'category',
        'title',
        'amount',
        'note',
        'user_id',
        'user_name',
    ];

    protected $casts = [
        'amount' => 'integer',
        'user_id' => 'integer',
    ];
}
