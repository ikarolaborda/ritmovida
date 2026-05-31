<?php

declare(strict_types=1);

namespace App\Actions\Workouts;

use App\Actions\Workouts\Concerns\PersistsWorkoutSets;
use App\Models\Workout;
use App\Services\Health\WorkoutCalorieCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Full-replace edit of a workout: overwrite the workout fields, rebuild its sets,
 * and re-snapshot the energy burned. A manual edit is treated as a manual
 * workout — provenance is reset (source cleared) and calories are recomputed from
 * MET, never carried over from a prior HealthKit import that the user has since
 * hand-edited.
 */
final class UpdateWorkout
{
    use PersistsWorkoutSets;

    public function __construct(private readonly WorkoutCalorieCalculator $calculator) {}

    /**
     * @param  list<array<string, mixed>>  $sets
     */
    public function execute(Workout $workout, ?string $startedAt, ?int $perceivedExertion, ?string $notes, array $sets): Workout
    {
        return DB::transaction(function () use ($workout, $startedAt, $perceivedExertion, $notes, $sets): Workout {
            $workout->forceFill([
                'source' => null,
                'started_at' => $startedAt !== null ? CarbonImmutable::parse($startedAt) : $workout->started_at,
                'perceived_exertion' => $perceivedExertion,
                'notes' => $notes,
            ])->save();

            $this->syncSetsAndEnergy($workout, $workout->user, $sets, null, null, $this->calculator);

            return $workout->load('sets.exercise');
        });
    }
}
