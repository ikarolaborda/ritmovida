<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('body_compositions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scale_reading_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();
            $table->decimal('body_fat_pct', 5, 2)->nullable();
            $table->decimal('visceral_fat', 4, 1)->nullable();
            $table->decimal('water_pct', 5, 2)->nullable();
            $table->unsignedInteger('muscle_mass_g')->nullable();
            $table->unsignedInteger('bone_mass_g')->nullable();
            $table->unsignedSmallInteger('bmr_kcal')->nullable();
            $table->unsignedTinyInteger('metabolic_age')->nullable();
            $table->decimal('bmi', 4, 1)->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('body_compositions');
    }
};
