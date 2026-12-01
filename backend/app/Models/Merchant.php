<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;

class Merchant extends Model
{
    use HasIncrementingId;

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'description',
        'address',
        'image',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Menu items milik merchant ini.
     */
    protected static function booted(): void
    {
        // Pengganti ON DELETE CASCADE; dihapus per model agar cascade menu ikut jalan.
        static::deleting(function (Merchant $merchant) {
            $merchant->menuItems()->get()->each->delete();
        });
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
