<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vital_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('measured_at');
            $table->string('kind', 32);
            // Generic paired values: HR/resting bpm or BP systolic in primary,
            // BP diastolic in secondary. Generic names avoid biasing the schema
            // toward a single vital type as more are added.
            $table->unsignedSmallInteger('primary_value');
            $table->unsignedSmallInteger('secondary_value')->nullable();
            $table->string('unit', 16);
            $table->string('source', 32);
            $table->string('external_uuid', 191);
            $table->jsonb('raw')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'external_uuid'], 'vital_readings_user_idem_unique');
            $table->index(['user_id', 'kind', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vital_readings');
    }
};
