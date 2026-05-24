<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scale_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('measured_at');
            $table->unsignedInteger('weight_g');
            $table->unsignedSmallInteger('impedance_ohm')->nullable();
            $table->boolean('stabilized')->default(true);
            $table->string('source', 32);
            $table->string('device_address', 64)->nullable();
            $table->jsonb('raw_payload')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'measured_at', 'weight_g'], 'scale_readings_user_idem_unique');
            $table->index(['user_id', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scale_readings');
    }
};
