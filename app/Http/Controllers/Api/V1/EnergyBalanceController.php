<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Services\Health\EnergyBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Today's deterministic energy picture for the mobile dashboard (web parity).
 *
 * A pure read computed by the same {@see EnergyBalanceService} the web Volt uses, so the numbers
 * cannot drift. It is intentionally outside the `subscribed` gate: the figures are the user's own
 * deterministic data, not an AI feature, and free users must see them.
 */
final class EnergyBalanceController
{
    public function __construct(private readonly EnergyBalanceService $energyBalance) {}

    public function __invoke(Request $request): JsonResponse
    {
        $balance = $this->energyBalance->forUser($request->user());

        return response()->json([
            'data' => [
                'food_kcal' => $balance->foodKcal,
                'exercise_kcal' => $balance->exerciseKcal,
                'movement_kcal' => $balance->movementKcal,
                'bmr_kcal' => $balance->bmrKcal,
                'balance_kcal' => $balance->balanceKcal,
                'balance_available' => $balance->balanceAvailable(),
                'is_deficit' => $balance->isDeficit(),
            ],
        ]);
    }
}
