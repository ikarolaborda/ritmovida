<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Meals\EstimateMealFromText;
use App\Enums\AiFeatureEnum;
use App\Http\Controllers\Api\V1\Concerns\ChecksCoachAiAvailability;
use App\Http\Requests\Api\V1\EstimateMealRequest;
use App\Services\Ai\EnsureAiQuota;
use Illuminate\Http\JsonResponse;

final class MealEstimateController
{
    use ChecksCoachAiAvailability;

    public function __construct(
        private readonly EstimateMealFromText $estimateMealFromText,
        private readonly EnsureAiQuota $quota,
    ) {}

    public function __invoke(EstimateMealRequest $request): JsonResponse
    {
        if (! $this->coachAiConfigured()) {
            return response()->json(['data' => ['ai_available' => false, 'items' => []]]);
        }

        $user = $request->user();
        $description = $request->validated(EstimateMealRequest::DESCRIPTION);

        $decision = $this->quota->evaluate($user, AiFeatureEnum::MealEstimate);

        if ($decision->shouldBlock()) {
            return response()->json($decision->toArray(), JsonResponse::HTTP_TOO_MANY_REQUESTS);
        }

        $items = $this->estimateMealFromText->execute($description);

        if ($items !== []) {
            $this->quota->recordInput($user, AiFeatureEnum::MealEstimate, $description);
        }

        return response()->json(['data' => ['ai_available' => true, 'items' => $items]]);
    }
}
