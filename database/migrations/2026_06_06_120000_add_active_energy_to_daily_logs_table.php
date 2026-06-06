<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_logs', function (Blueprint $table): void {
            // The gross Apple Watch "Move" total for the day (all active energy,
            // including any burned during workouts). Net "movement" is derived at
            // read time by subtracting the HealthKit-imported workout energy, so
            // this column always holds the raw device total — never a pre-netted value.
            $table->unsignedInteger('active_energy_kcal')->nullable()->after('steps');
        });
    }

    public function down(): void
    {
        Schema::table('daily_logs', function (Blueprint $table): void {
            $table->dropColumn('active_energy_kcal');
        });
    }
};
