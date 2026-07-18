<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('blood_glucose_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('measured_at');
            $table->date('recorded_date');
            $table->string('period', 16);
            $table->string('measurement_context', 24)->default('unspecified');
            $table->unsignedSmallInteger('value_mg_dl');
            $table->string('source', 32)->default('manual');
            $table->string('notes', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'recorded_date', 'period'], 'blood_glucose_user_daily_period_unique');
            $table->index(['user_id', 'measured_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('blood_glucose_readings');
    }
};
