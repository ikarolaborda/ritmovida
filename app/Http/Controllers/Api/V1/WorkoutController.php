<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Workouts\LogWorkout;
use App\Actions\Workouts\UpdateWorkout;
use App\Enums\WorkoutSourceEnum;
use App\Http\Controllers\Api\V1\Concerns\FiltersByDay;
use App\Http\Requests\Api\V1\StoreWorkoutRequest;
use App\Http\Resources\Api\V1\WorkoutResource;
use App\Models\Workout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class WorkoutController
{
    use FiltersByDay;

    public function __construct(
        private readonly LogWorkout $logWorkout,
        private readonly UpdateWorkout $updateWorkout,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'since' => ['nullable', 'date'],
            'date' => ['nullable', 'date'],
        ]);

        $query = $request->user()
            ->workouts()
            ->with('sets.exercise')
            ->limit((int) $request->integer('limit', 30));

        $date = $request->date('date');
        $since = $request->date('since');

        if ($date !== null) {
            // Day selector: only the chosen day, newest first within it.
            $this->applyDayWindow($query, $date, 'started_at');
            $query->orderByDesc('started_at');
        } elseif ($since !== null) {
            // Delta sync: only rows changed after the client's high-water mark, oldest
            // first with a deterministic id tiebreak so same-timestamp rows aren't skipped.
            $query->where('updated_at', '>', $since)
                ->orderBy('updated_at')
                ->orderBy('id');
        } else {
            $query->orderByDesc('started_at');
        }

        return WorkoutResource::collection($query->get());
    }

    public function store(StoreWorkoutRequest $request): JsonResponse
    {
        $source = $request->validated(StoreWorkoutRequest::SOURCE);
        $activeEnergyKcal = $request->validated(StoreWorkoutRequest::ACTIVE_ENERGY_KCAL);

        $workout = $this->logWorkout->execute(
            user: $request->user(),
            startedAt: $request->validated(StoreWorkoutRequest::STARTED_AT),
            perceivedExertion: $request->validated(StoreWorkoutRequest::PERCEIVED_EXERTION),
            notes: $request->validated(StoreWorkoutRequest::NOTES),
            sets: $request->validated(StoreWorkoutRequest::SETS),
            clientGeneratedUuid: $request->validated(StoreWorkoutRequest::CLIENT_GENERATED_UUID),
            source: $source !== null ? WorkoutSourceEnum::from($source) : null,
            activeEnergyKcal: $activeEnergyKcal !== null ? (int) $activeEnergyKcal : null,
        );

        $status = $workout->wasRecentlyCreated
            ? JsonResponse::HTTP_CREATED
            : JsonResponse::HTTP_OK;

        return WorkoutResource::make($workout->load('sets.exercise'))
            ->response()
            ->setStatusCode($status);
    }

    public function update(StoreWorkoutRequest $request, Workout $workout): WorkoutResource
    {
        $this->authorizeOwnership($request, $workout);

        $updated = $this->updateWorkout->execute(
            workout: $workout,
            startedAt: $request->validated(StoreWorkoutRequest::STARTED_AT),
            perceivedExertion: $request->validated(StoreWorkoutRequest::PERCEIVED_EXERTION),
            notes: $request->validated(StoreWorkoutRequest::NOTES),
            sets: $request->validated(StoreWorkoutRequest::SETS),
        );

        return WorkoutResource::make($updated);
    }

    public function destroy(Request $request, Workout $workout): Response
    {
        $this->authorizeOwnership($request, $workout);

        $workout->delete();

        return response()->noContent();
    }

    /**
     * 404 (not 403) for a workout the user doesn't own, so ownership isn't leaked —
     * the same convention as the other resource controllers.
     */
    private function authorizeOwnership(Request $request, Workout $workout): void
    {
        abort_unless($workout->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);
    }
}
