<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scale_readings', function (Blueprint $table): void {
            // Stable id of an externally-sourced (e.g. HealthKit) derived sample,
            // used as the idempotency key for the /measurements path and for
            // loop-prevention. Nullable: raw-hex readings carry no external id and
            // both Postgres and SQLite treat NULLs as distinct under the unique index.
            $table->uuid('external_uuid')->nullable();

            $table->unique(['user_id', 'external_uuid'], 'scale_readings_user_external_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('scale_readings', function (Blueprint $table): void {
            $table->dropUnique('scale_readings_user_external_uuid_unique');
            $table->dropColumn('external_uuid');
        });
    }
};
