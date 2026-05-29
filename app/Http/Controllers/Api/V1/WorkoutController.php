<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Workouts\LogWorkout;
use App\Enums\WorkoutSourceEnum;
use App\Http\Requests\Api\V1\StoreWorkoutRequest;
use App\Http\Resources\Api\V1\WorkoutResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class WorkoutController
{
    public function __construct(private readonly LogWorkout $logWorkout) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['since' => ['nullable', 'date']]);

        $query = $request->user()
            ->workouts()
            ->with('sets.exercise')
            ->limit((int) $request->integer('limit', 30));

        $since = $request->date('since');

        if ($since !== null) {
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
}
