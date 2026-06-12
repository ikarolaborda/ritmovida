<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Services\Health\DeficitProjectionService;
use App\Services\Health\EnergyBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Day-by-day deficit history plus deterministic trend/goal/today insights.
 *
 * A pure read shared by web and mobile, computed by the same services so the
 * numbers cannot drift. Deliberately OUTSIDE the `subscribed` gate: these are
 * the user's own deterministic figures, not an AI feature. The `days` window
 * is clamped server-side to 7..90 rather than rejected.
 */
final class EnergyBalanceHistoryController
{
    public function __construct(
        private readonly EnergyBalanceService $energyBalance,
        private readonly DeficitProjectionService $projection,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $history = $this->energyBalance->historyForUser($user, (int) $request->query('days', '30'));
        $projection = $this->projection->forUser($user, $history);

        return response()->json([
            'data' => [
                'timezone' => $history->timezone,
                'window_days' => $history->windowDays,
                'generated_at' => now()->toIso8601String(),
                'days' => $history->toArray(),
                'summary' => $projection->summaryArray(),
                'goal' => $projection->goalArray(),
                'today' => $projection->todayArray(),
            ],
        ]);
    }
}
