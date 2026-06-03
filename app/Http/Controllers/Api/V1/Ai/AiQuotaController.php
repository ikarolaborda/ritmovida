<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ai;

use App\Enums\AiFeatureEnum;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Ai\QuotaDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only view of the caller's monthly AI quota per pool, so the mobile client can show the
 * free-tier allowance next to the estimate and coach actions (web parity for the usage meter).
 *
 * It only reads {@see EnsureAiQuota} — the same source the gate and the web meter use, so the
 * numbers cannot drift — and never records usage or blocks. `entitled` is per-user; the client
 * hides the meter when it is true (a paid fair-use cap is not a user-facing limit).
 */
final class AiQuotaController
{
    public function __construct(private readonly EnsureAiQuota $quota) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $estimations = $this->quota->evaluate($user, AiFeatureEnum::MealEstimate);
        $coachMessages = $this->quota->evaluate($user, AiFeatureEnum::CoachMessage);

        return response()->json([
            'data' => [
                'entitled' => $estimations->entitled,
                'pools' => [
                    'estimations' => $this->pool($estimations),
                    'coach_messages' => $this->pool($coachMessages),
                ],
            ],
        ]);
    }

    /**
     * @return array{used: int, limit: int|null, remaining: int|null, reset_at: string}
     */
    private function pool(QuotaDecision $decision): array
    {
        return [
            'used' => $decision->used,
            'limit' => $decision->limit,
            'remaining' => $decision->remaining,
            'reset_at' => $decision->resetAt->toIso8601String(),
        ];
    }
}
