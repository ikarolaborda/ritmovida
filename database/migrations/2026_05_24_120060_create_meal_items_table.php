<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meal_id')->constrained()->cascadeOnDelete();
            // "food" is an uncountable noun in Laravel's pluralizer, so
            // ->constrained() would look for a non-existent `food` table.
            $table->foreignId('food_id')->constrained('foods')->restrictOnDelete();
            $table->decimal('grams', 7, 2);
            $table->timestampsTz();

            $table->index('meal_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_items');
    }
};
