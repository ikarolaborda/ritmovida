<?php

declare(strict_types=1);

namespace App\Actions\Workouts;

use App\Actions\Workouts\Concerns\PersistsWorkoutSets;
use App\Enums\WorkoutSourceEnum;
use App\Models\User;
use App\Models\Workout;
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
    use PersistsWorkoutSets;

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

                $workout = Workout::query()->create([
                    'user_id' => $user->id,
                    'client_generated_uuid' => $clientGeneratedUuid,
                    'source' => $source,
                    'started_at' => $start,
                    'perceived_exertion' => $perceivedExertion,
                    'notes' => $notes,
                ]);

                $this->syncSetsAndEnergy($workout, $user, $sets, $source, $activeEnergyKcal, $this->calculator);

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
