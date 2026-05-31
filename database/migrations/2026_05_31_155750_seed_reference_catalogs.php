<?php

declare(strict_types=1);

use Database\Seeders\ExerciseSeeder;
use Database\Seeders\FoodSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Backfill the reference catalogs (exercises, foods) on environments that only
     * run `migrate` and never `db:seed` — notably the Azure migrate-first deploy.
     * Without this the prod `exercises` table is empty, so GET /exercises returns
     * nothing and both the mobile workout import and manual workout logging fail
     * (sets.*.exercise_id has no valid id to reference).
     *
     * Skipped under the test runner: RefreshDatabase replays every migration, so an
     * unguarded seed here would inject the full catalog into each test's database and
     * break count-based assertions. The seeders are idempotent (updateOrCreate), so
     * this is safe to run on every deploy.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        (new ExerciseSeeder)->run();
        (new FoodSeeder)->run();
    }

    /**
     * No-op: reference rows are durable and foreign-keyed by workouts/meals, so a
     * rollback must not delete them. This migration is schema-less backfill only.
     */
    public function down(): void
    {
        //
    }
};
