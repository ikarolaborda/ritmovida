<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Meals\EstimateMealFromLabel;
use App\Enums\AiFeatureEnum;
use App\Http\Controllers\Api\V1\Concerns\ChecksCoachAiAvailability;
use App\Http\Requests\Api\V1\ScanMealLabelRequest;
use App\Services\Ai\EnsureAiQuota;
use Illuminate\Http\JsonResponse;

/**
 * OCR a packaged food's Nutrition Facts photo into reviewable per-100g items.
 *
 * Mirrors {@see MealEstimateController}: same envelope, same `subscribed` gate,
 * same {@see AiFeatureEnum::MealEstimate} pool (a label scan is another
 * meal-estimation input, not a distinct billed surface). The uploaded photo is
 * ephemeral — written to a temp path, read once, and deleted in a finally.
 */
final class MealLabelScanController
{
    use ChecksCoachAiAvailability;

    public function __construct(
        private readonly EstimateMealFromLabel $estimateMealFromLabel,
        private readonly EnsureAiQuota $quota,
    ) {}

    public function __invoke(ScanMealLabelRequest $request): JsonResponse
    {
        if (! $this->coachAiConfigured()) {
            return response()->json(['data' => ['ai_available' => false, 'items' => []]]);
        }

        $user = $request->user();

        $decision = $this->quota->evaluate($user, AiFeatureEnum::MealEstimate);

        if ($decision->shouldBlock()) {
            return response()->json($decision->toArray(), JsonResponse::HTTP_TOO_MANY_REQUESTS);
        }

        $file = $request->file(ScanMealLabelRequest::IMAGE);
        $path = $file->getRealPath();
        $fingerprint = 'meal-label:'.hash_file('sha1', $path);

        try {
            $items = $this->estimateMealFromLabel->execute($path, $file->getMimeType());
        } finally {
            @unlink($path);
        }

        if ($items !== []) {
            $this->quota->recordInput($user, AiFeatureEnum::MealEstimate, $fingerprint);
        }

        return response()->json(['data' => ['ai_available' => true, 'items' => $items]]);
    }
}
