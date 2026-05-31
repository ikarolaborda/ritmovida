<?php

declare(strict_types=1);

namespace App\Actions\Workouts\Concerns;

use App\Enums\WorkoutSourceEnum;
use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSet;
use App\Services\Health\WorkoutCalorieCalculator;

/**
 * Shared set materialization + energy snapshot for create (LogWorkout) and
 * full-replace edit (UpdateWorkout): wipe any existing sets, rebuild them from
 * the payload (skipping unknown exercises), derive ended_at from the total
 * duration, and snapshot calories from the persisted sets so the stored number
 * always matches what was saved.
 */
trait PersistsWorkoutSets
{
    /**
     * @param  list<array<string, mixed>>  $sets
     */
    protected function syncSetsAndEnergy(
        Workout $workout,
        User $user,
        array $sets,
        ?WorkoutSourceEnum $source,
        ?int $activeEnergyKcal,
        WorkoutCalorieCalculator $calculator
    ): void {
        $workout->sets()->delete();

        $totalSeconds = 0;

        foreach ($sets as $set) {
            $exerciseId = (int) ($set['exercise_id'] ?? 0);

            if ($exerciseId <= 0 || Exercise::query()->whereKey($exerciseId)->doesntExist()) {
                continue;
            }

            $durationS = (int) round(((float) ($set['minutes'] ?? 0)) * 60);
            $totalSeconds += $durationS;

            WorkoutSet::query()->create([
                'workout_id' => $workout->id,
                'exercise_id' => $exerciseId,
                'reps' => ($set['reps'] ?? null) !== null && $set['reps'] !== '' ? (int) $set['reps'] : null,
                'weight_g' => ($set['weight_kg'] ?? null) !== null && $set['weight_kg'] !== '' ? (int) round(((float) $set['weight_kg']) * 1000) : null,
                'duration_s' => $durationS > 0 ? $durationS : null,
            ]);
        }

        $workout->ended_at = $workout->started_at && $totalSeconds > 0
            ? $workout->started_at->copy()->addSeconds($totalSeconds)
            : null;

        if ($source === WorkoutSourceEnum::HealthKit && $activeEnergyKcal !== null) {
            // HealthKit's device-measured active energy is taken as-given; we never
            // re-derive it from MET. bodyweight_g_used stays null to mark this calorie
            // figure as measured rather than MET-computed.
            $workout->calories_kcal = $activeEnergyKcal;
            $workout->bodyweight_g_used = null;
        } else {
            $bodyweightG = $calculator->bodyweightGramsFor($user, $workout->started_at);
            $effectiveG = $bodyweightG ?? $calculator->fallbackBodyweightGrams();

            $persistedSets = $workout->sets()
                ->with('exercise')
                ->get()
                ->map(static fn (WorkoutSet $s): array => [
                    'met' => (float) ($s->exercise?->met ?? 0),
                    'duration_s' => (int) ($s->duration_s ?? 0),
                ])
                ->all();

            $workout->calories_kcal = $calculator->totalKcal($persistedSets, $effectiveG);
            $workout->bodyweight_g_used = $bodyweightG;
        }

        $workout->save();
    }
}
