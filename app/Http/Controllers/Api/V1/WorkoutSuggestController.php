<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Workouts\SuggestWorkout;
use App\Enums\AiFeatureEnum;
use App\Http\Controllers\Api\V1\Concerns\ChecksCoachAiAvailability;
use App\Http\Requests\Api\V1\SuggestWorkoutRequest;
use App\Services\Ai\EnsureAiQuota;
use Illuminate\Http\JsonResponse;

final class WorkoutSuggestController
{
    use ChecksCoachAiAvailability;

    public function __construct(
        private readonly SuggestWorkout $suggestWorkout,
        private readonly EnsureAiQuota $quota,
    ) {}

    public function __invoke(SuggestWorkoutRequest $request): JsonResponse
    {
        if (! $this->coachAiConfigured()) {
            return response()->json(['data' => ['ai_available' => false, 'items' => []]]);
        }

        $user = $request->user();
        $focus = $request->validated(SuggestWorkoutRequest::FOCUS);

        $decision = $this->quota->evaluate($user, AiFeatureEnum::WorkoutSuggest);

        if ($decision->shouldBlock()) {
            return response()->json($decision->toArray(), JsonResponse::HTTP_TOO_MANY_REQUESTS);
        }

        $items = $this->suggestWorkout->execute($focus);

        if ($items !== []) {
            $this->quota->recordInput($user, AiFeatureEnum::WorkoutSuggest, $focus);
        }

        return response()->json(['data' => ['ai_available' => true, 'items' => $items]]);
    }
}
