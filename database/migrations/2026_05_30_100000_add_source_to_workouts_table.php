<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table): void {
            // Provenance for interop imports. NULL = legacy/manual (Heartbeat-owned,
            // MET-derived calories); 'healthkit' = externally measured, non-authoritative.
            // No ->after() so the migration stays Postgres + SQLite compatible.
            $table->string('source')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table): void {
            $table->dropColumn('source');
        });
    }
};
