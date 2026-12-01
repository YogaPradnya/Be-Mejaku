<?php

namespace App\Models;

use App\Models\Concerns\HasIncrementingId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;

class MenuItem extends Model
{
    use HasIncrementingId;

    /** Slug kategori; harus sama dengan MENU_CATEGORIES di FE pelanggan. */
    const CATEGORIES = [
        'makanan-utama' => 'Makanan Utama',
        'sate-bakaran' => 'Sate & Bakaran',
        'hidangan-berkuah' => 'Hidangan Berkuah',
        'kudapan-snack' => 'Kudapan & Snack',
        'minuman-dessert' => 'Minuman & Penutup',
    ];

    protected $attributes = [
        'category' => 'makanan-utama',
        'stock' => 0,
        'has_spice_option' => true,
        'rating' => 0.0,
        'rating_count' => 0,
        'is_available' => true,
    ];

    protected $fillable = [
        'merchant_id',
        'category',
        'name',
        'slug',
        'description',
        'base_price',
        'stock',
        'has_spice_option',
        'rating',
        'rating_count',
        'image',
        'is_available',
    ];

    protected $casts = [
        'merchant_id' => 'integer',
        'base_price' => 'integer',
        'stock' => 'integer',
        'has_spice_option' => 'boolean',
        'rating' => 'decimal:1',
        'rating_count' => 'integer',
        'is_available' => 'boolean',
    ];

    /**
     * Merchant pemilik menu ini.
     */
    protected static function booted(): void
    {
        // Pengganti ON DELETE CASCADE dari skema SQL lama.
        static::deleting(function (MenuItem $item) {
            $item->portions()->delete();
            $item->addons()->delete();
            $item->ratings()->delete();
        });
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * Pilihan porsi untuk menu ini.
     */
    public function portions(): HasMany
    {
        return $this->hasMany(MenuPortion::class)->orderBy('sort_order');
    }

    /**
     * Pelengkap (addon) untuk menu ini.
     */
    public function addons(): HasMany
    {
        return $this->hasMany(MenuAddon::class)->orderBy('sort_order');
    }

    /**
     * Ulasan dan rating untuk menu ini.
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(MenuRating::class)->latest();
    }

    /**
     * Hitung ulang dan simpan rata-rata rating serta jumlah ulasan.
     */
    public function refreshRatingStats(): void
    {
        $this->rating_count = $this->ratings()->count();
        $this->rating = round((float) ($this->ratings()->avg('rating') ?: 0), 1);
        $this->save();
    }
}

