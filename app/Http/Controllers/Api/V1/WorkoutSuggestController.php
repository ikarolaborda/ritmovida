<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Workouts\SuggestWorkout;
use App\Http\Controllers\Api\V1\Concerns\ChecksCoachAiAvailability;
use App\Http\Requests\Api\V1\SuggestWorkoutRequest;
use Illuminate\Http\JsonResponse;

final class WorkoutSuggestController
{
    use ChecksCoachAiAvailability;

    public function __construct(private readonly SuggestWorkout $suggestWorkout) {}

    public function __invoke(SuggestWorkoutRequest $request): JsonResponse
    {
        if (! $this->coachAiConfigured()) {
            return response()->json(['data' => ['ai_available' => false, 'items' => []]]);
        }

        $items = $this->suggestWorkout->execute(
            $request->validated(SuggestWorkoutRequest::FOCUS),
        );

        return response()->json(['data' => ['ai_available' => true, 'items' => $items]]);
    }
}
