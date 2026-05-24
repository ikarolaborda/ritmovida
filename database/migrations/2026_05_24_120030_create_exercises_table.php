<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('category', 64)->nullable();
            $table->decimal('met', 4, 2)->default(3.5);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercises');
    }
};
