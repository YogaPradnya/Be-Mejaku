<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $collection) {
            $collection->index('shift_id');
            $collection->index('carried_over_from');
            $collection->index('cancelled_at');
        });

        Schema::create('cash_movements', function (Blueprint $collection) {
            $collection->index('shift_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $collection) {
            $collection->dropIndex(['shift_id']);
            $collection->dropIndex(['carried_over_from']);
            $collection->dropIndex(['cancelled_at']);
        });

        Schema::dropIfExists('cash_movements');
    }
};
