<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Workouts\LogWorkout;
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
        $workouts = $request->user()
            ->workouts()
            ->with('sets.exercise')
            ->orderByDesc('started_at')
            ->limit((int) $request->integer('limit', 30))
            ->get();

        return WorkoutResource::collection($workouts);
    }

    public function store(StoreWorkoutRequest $request): JsonResponse
    {
        $workout = $this->logWorkout->execute(
            user: $request->user(),
            startedAt: $request->validated(StoreWorkoutRequest::STARTED_AT),
            perceivedExertion: $request->validated(StoreWorkoutRequest::PERCEIVED_EXERTION),
            notes: $request->validated(StoreWorkoutRequest::NOTES),
            sets: $request->validated(StoreWorkoutRequest::SETS),
        );

        return WorkoutResource::make($workout->load('sets.exercise'))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
