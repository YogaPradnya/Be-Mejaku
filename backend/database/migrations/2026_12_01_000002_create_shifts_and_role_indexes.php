<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $collection) {
            // Hanya boleh ada satu shift berstatus open dalam satu waktu.
            $collection->unique('status', 'one_open_shift', null, [
                'partialFilterExpression' => ['status' => 'open'],
            ]);
            $collection->index('opened_at');
            $collection->index('user_id');
        });

        Schema::table('payments', function (Blueprint $collection) {
            $collection->index(['status', 'paid_at']);
            $collection->index('shift_id');
        });

        Schema::table('users', function (Blueprint $collection) {
            $collection->index('role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');

        Schema::table('payments', function (Blueprint $collection) {
            $collection->dropIndex(['status', 'paid_at']);
            $collection->dropIndex(['shift_id']);
        });

        Schema::table('users', function (Blueprint $collection) {
            $collection->dropIndex(['role']);
        });
    }
};
