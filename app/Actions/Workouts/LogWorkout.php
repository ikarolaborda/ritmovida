<?php

declare(strict_types=1);

namespace App\Actions\Workouts;

use App\Enums\WorkoutSourceEnum;
use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSet;
use App\Services\Health\WorkoutCalorieCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Persist a workout and its sets, then snapshot the energy burned. Calories are
 * computed inside the transaction from the persisted sets (not the raw input)
 * so the stored number always matches what was saved. Shared by the manual
 * form and the AI suggestion flow.
 */
final class LogWorkout
{
    public function __construct(private readonly WorkoutCalorieCalculator $calculator) {}

    /**
     * @param  list<array<string, mixed>>  $sets  each: exercise_id, minutes, reps, weight_kg
     */
    public function execute(
        User $user,
        ?string $startedAt,
        ?int $perceivedExertion,
        ?string $notes,
        array $sets,
        ?string $clientGeneratedUuid = null,
        ?WorkoutSourceEnum $source = null,
        ?int $activeEnergyKcal = null,
    ): Workout {
        if ($clientGeneratedUuid !== null) {
            $existing = $this->findByClientUuid($user, $clientGeneratedUuid);

            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($user, $startedAt, $perceivedExertion, $notes, $sets, $clientGeneratedUuid, $source, $activeEnergyKcal): Workout {
                $start = $startedAt !== null ? CarbonImmutable::parse($startedAt) : CarbonImmutable::now();

                $totalSeconds = 0;

                $workout = Workout::query()->create([
                    'user_id' => $user->id,
                    'client_generated_uuid' => $clientGeneratedUuid,
                    'source' => $source,
                    'started_at' => $start,
                    'perceived_exertion' => $perceivedExertion,
                    'notes' => $notes,
                ]);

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

                if ($workout->started_at && $totalSeconds > 0) {
                    $workout->ended_at = $workout->started_at->copy()->addSeconds($totalSeconds);
                }

                if ($source === WorkoutSourceEnum::HealthKit && $activeEnergyKcal !== null) {
                    // HealthKit's device-measured active energy is taken as-given; we never
                    // re-derive it from MET. HealthKit is an interop side-channel, not a
                    // calorie source Heartbeat owns — mirrors how external body samples
                    // bypass the raw scale decoder. bodyweight_g_used stays null to mark
                    // this calorie figure as measured rather than MET-computed.
                    $workout->calories_kcal = $activeEnergyKcal;
                    $workout->bodyweight_g_used = null;
                } else {
                    $bodyweightG = $this->calculator->bodyweightGramsFor($user, $start);
                    $effectiveG = $bodyweightG ?? $this->calculator->fallbackBodyweightGrams();

                    $persistedSets = $workout->sets()
                        ->with('exercise')
                        ->get()
                        ->map(static fn (WorkoutSet $s): array => [
                            'met' => (float) ($s->exercise?->met ?? 0),
                            'duration_s' => (int) ($s->duration_s ?? 0),
                        ])
                        ->all();

                    $workout->calories_kcal = $this->calculator->totalKcal($persistedSets, $effectiveG);
                    $workout->bodyweight_g_used = $bodyweightG;
                }

                $workout->save();

                return $workout->load('sets.exercise');
            });
        } catch (QueryException $exception) {
            // A concurrent replay of the same client_generated_uuid lost the race to the
            // unique index; return the row the winner persisted (idempotent), else rethrow.
            if ($clientGeneratedUuid !== null) {
                $existing = $this->findByClientUuid($user, $clientGeneratedUuid);

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    private function findByClientUuid(User $user, string $clientGeneratedUuid): ?Workout
    {
        return Workout::query()
            ->where('user_id', $user->id)
            ->where('client_generated_uuid', $clientGeneratedUuid)
            ->with('sets.exercise')
            ->first();
    }
}
