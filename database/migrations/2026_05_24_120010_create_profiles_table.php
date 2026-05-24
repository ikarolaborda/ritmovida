<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();
            $table->string('sex', 16)->nullable();
            $table->date('dob')->nullable();
            $table->decimal('height_cm', 5, 2)->nullable();
            $table->string('activity_level', 32)->nullable();
            $table->unsignedInteger('target_weight_g')->nullable();
            $table->unsignedSmallInteger('target_calories_kcal')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
