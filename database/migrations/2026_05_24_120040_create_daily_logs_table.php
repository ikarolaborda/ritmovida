<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('logged_on');
            $table->unsignedInteger('water_ml')->default(0);
            $table->unsignedSmallInteger('sleep_minutes')->default(0);
            $table->unsignedInteger('steps')->default(0);
            $table->string('mood', 16)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'logged_on']);
            $table->index('logged_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_logs');
    }
};
