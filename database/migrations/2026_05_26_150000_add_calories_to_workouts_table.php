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
            // Snapshot of energy burned, computed at log time. Persisted (not
            // recomputed) so a later bodyweight change or MET seed edit can't
            // rewrite history. bodyweight_g_used records the provenance — null
            // means the default fallback was used because no reading existed.
            $table->unsignedInteger('calories_kcal')->nullable()->after('perceived_exertion');
            $table->unsignedInteger('bodyweight_g_used')->nullable()->after('calories_kcal');
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table): void {
            $table->dropColumn(['calories_kcal', 'bodyweight_g_used']);
        });
    }
};
