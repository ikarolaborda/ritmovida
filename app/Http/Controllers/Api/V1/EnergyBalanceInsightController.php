<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Health\GenerateEnergyBalanceInsight;
use App\Enums\AiFeatureEnum;
use App\Http\Controllers\Api\V1\Concerns\ChecksCoachAiAvailability;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Health\DeficitProjectionService;
use App\Services\Health\EnergyBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * On-demand AI interpretation of today's energy balance (mobile parity with the web dashboard).
 * The numbers are computed deterministically; the AI only ever explains them. Gated like the other
 * mobile AI surfaces (the `subscribed` middleware) and metered against the EnergyInsight quota pool;
 * usage is recorded only on a successful, non-null generation.
 */
final class EnergyBalanceInsightController
{
    use ChecksCoachAiAvailability;

    public function __construct(
        private readonly EnergyBalanceService $energyBalance,
        private readonly DeficitProjectionService $projection,
        private readonly GenerateEnergyBalanceInsight $insight,
        private readonly EnsureAiQuota $quota,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->coachAiConfigured()) {
            return response()->json(['data' => ['ai_available' => false, 'insight' => null]]);
        }

        $user = $request->user();
        $balance = $this->energyBalance->forUser($user);

        if (! $balance->balanceAvailable()) {
            return response()->json(['data' => ['ai_available' => true, 'insight' => null, 'balance_available' => false]]);
        }

        $decision = $this->quota->evaluate($user, AiFeatureEnum::EnergyInsight);

        if ($decision->shouldBlock()) {
            return response()->json($decision->toArray(), JsonResponse::HTTP_TOO_MANY_REQUESTS);
        }

        $history = $this->energyBalance->historyForUser($user);

        $text = $this->insight->execute($user, $balance, $this->projection->forUser($user, $history));

        if ($text === null) {
            return response()->json(['data' => ['ai_available' => true, 'insight' => null]]);
        }

        $this->quota->recordInput($user, AiFeatureEnum::EnergyInsight, 'energy-insight:'.now()->toDateString());

        return response()->json(['data' => ['ai_available' => true, 'insight' => $text]]);
    }
}
