<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_profiles', function (Blueprint $collection) {
            $collection->unique('user_id');
        });

        Schema::create('payroll_records', function (Blueprint $collection) {
            $collection->unique(['user_id', 'date']);
            $collection->index('date');
        });

        Schema::create('operational_expenses', function (Blueprint $collection) {
            $collection->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_profiles');
        Schema::dropIfExists('payroll_records');
        Schema::dropIfExists('operational_expenses');
    }
};
