<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foods', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->unsignedSmallInteger('kcal_per_100g');
            $table->decimal('protein_g_per_100g', 6, 2)->default(0);
            $table->decimal('carbs_g_per_100g', 6, 2)->default(0);
            $table->decimal('fat_g_per_100g', 6, 2)->default(0);
            $table->decimal('fiber_g_per_100g', 6, 2)->default(0);
            $table->timestampsTz();

            $table->unique(['name', 'brand']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foods');
    }
};
