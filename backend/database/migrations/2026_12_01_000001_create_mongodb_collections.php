<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

/**
 * MongoDB tidak punya skema kolom; migrasi ini hanya membuat collection
 * beserta index (unik & pencarian) pengganti constraint SQL lama.
 */
return new class extends Migration
{
    /**
     * Index unik yang hanya berlaku bila field berisi string, agar banyak
     * dokumen boleh bernilai null (perilaku UNIQUE nullable di SQL).
     */
    private function uniqueWhenString(Blueprint $collection, string $field): void
    {
        $collection->unique($field, null, null, [
            'partialFilterExpression' => [$field => ['$type' => 'string']],
        ]);
    }

    public function up(): void
    {
        Schema::create('users', function (Blueprint $collection) {
            $collection->unique('email');
        });

        Schema::create('password_reset_tokens', function (Blueprint $collection) {
            $collection->unique('email');
        });

        Schema::create('sessions', function (Blueprint $collection) {
            $collection->index('user_id');
            $collection->index('last_activity');
        });

        Schema::create('merchants');

        Schema::create('menu_items', function (Blueprint $collection) {
            $collection->unique('slug');
            $collection->index('merchant_id');
        });

        Schema::create('menu_portions', function (Blueprint $collection) {
            $collection->index('menu_item_id');
        });

        Schema::create('menu_addons', function (Blueprint $collection) {
            $collection->index('menu_item_id');
        });

        Schema::create('spice_levels');

        Schema::create('tables', function (Blueprint $collection) {
            $collection->unique('code');
        });

        Schema::create('orders', function (Blueprint $collection) {
            $collection->unique('order_number');
            $this->uniqueWhenString($collection, 'idempotency_key');
            $collection->index('table_id');
            $collection->index('created_at');
            $collection->index('payment_status');
        });

        Schema::create('order_items', function (Blueprint $collection) {
            $collection->index('order_id');
            $collection->index('menu_item_id');
        });

        Schema::create('order_item_addons', function (Blueprint $collection) {
            $collection->index('order_item_id');
        });

        Schema::create('payments', function (Blueprint $collection) {
            $collection->index('order_id');
            $this->uniqueWhenString($collection, 'midtrans_order_id');
        });

        Schema::create('promo_codes', function (Blueprint $collection) {
            $collection->unique('code');
        });

        Schema::create('menu_ratings', function (Blueprint $collection) {
            $collection->index('menu_item_id');
        });

        Schema::create('menu_reviews', function (Blueprint $collection) {
            $collection->index('menu_item_id');
        });

        Schema::create('order_audit_logs', function (Blueprint $collection) {
            $collection->index('order_number');
        });

        Schema::create('cache', function (Blueprint $collection) {
            $collection->expire('expires_at', 0);
        });

        Schema::create('cache_locks', function (Blueprint $collection) {
            $collection->expire('expires_at', 0);
        });

        Schema::create('jobs', function (Blueprint $collection) {
            $collection->index(['queue', 'reserved_at']);
        });

        Schema::create('job_batches');

        Schema::create('failed_jobs', function (Blueprint $collection) {
            $collection->unique('uuid');
        });
    }

    public function down(): void
    {
        foreach ([
            'users', 'password_reset_tokens', 'sessions', 'merchants', 'menu_items',
            'menu_portions', 'menu_addons', 'spice_levels', 'tables', 'orders',
            'order_items', 'order_item_addons', 'payments', 'promo_codes', 'menu_ratings',
            'menu_reviews', 'order_audit_logs', 'cache', 'cache_locks', 'jobs',
            'job_batches', 'failed_jobs', 'counters',
        ] as $collection) {
            Schema::dropIfExists($collection);
        }
    }
};
