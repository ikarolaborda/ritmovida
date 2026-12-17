<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_items', function (Blueprint $table): void {
            // Existing meals continue using their original catalog entries.
            $table->json('nutrition_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('meal_items', function (Blueprint $table): void {
            $table->dropColumn('nutrition_snapshot');
        });
    }
};
