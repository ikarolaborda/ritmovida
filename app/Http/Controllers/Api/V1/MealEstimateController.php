<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Meals\EstimateMealFromText;
use App\Http\Controllers\Api\V1\Concerns\ChecksCoachAiAvailability;
use App\Http\Requests\Api\V1\EstimateMealRequest;
use Illuminate\Http\JsonResponse;

final class MealEstimateController
{
    use ChecksCoachAiAvailability;

    public function __construct(private readonly EstimateMealFromText $estimateMealFromText) {}

    public function __invoke(EstimateMealRequest $request): JsonResponse
    {
        if (! $this->coachAiConfigured()) {
            return response()->json(['data' => ['ai_available' => false, 'items' => []]]);
        }

        $items = $this->estimateMealFromText->execute(
            $request->validated(EstimateMealRequest::DESCRIPTION),
        );

        return response()->json(['data' => ['ai_available' => true, 'items' => $items]]);
    }
}
