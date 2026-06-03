<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiFeatureEnum;
use Carbon\CarbonInterface;

/**
 * The outcome of a quota check for one AI feature. `allowed` reflects the quota math alone; whether a
 * surface actually blocks is {@see self::shouldBlock()}, which additionally requires enforcement to be
 * on. During the observe-only rollout (enforcement OFF) `allowed` may be false while `shouldBlock()`
 * stays false — the call still proceeds and is still metered.
 */
final readonly class QuotaDecision
{
    public function __construct(
        public bool $allowed,
        public string $reason,
        public ?int $limit,
        public int $used,
        public ?int $remaining,
        public bool $entitled,
        public bool $enforcementActive,
        public AiFeatureEnum $feature,
        public CarbonInterface $resetAt,
    ) {}

    /**
     * Deny only when enforcement is on AND the quota is exhausted. Fails open by construction: with
     * the flag off this is always false, so no user is ever blocked during the rollout.
     */
    public function shouldBlock(): bool
    {
        return $this->enforcementActive && ! $this->allowed;
    }

    /**
     * The machine-usable deny payload — the API 429 body and the web upsell signal. `reason` lets a
     * client distinguish a free-quota block from a paid fair-use block. `upgrade_url` is null for an
     * already-entitled user who hit the fair-use cap (they have nothing to upgrade to); a free user
     * gets the plan page.
     *
     * @return array{feature: string, reason: string, used: int, limit: int|null, reset_at: string, upgrade_url: string|null}
     */
    public function toArray(): array
    {
        return [
            'feature' => $this->feature->value,
            'reason' => $this->reason,
            'used' => $this->used,
            'limit' => $this->limit,
            'reset_at' => $this->resetAt->toIso8601String(),
            'upgrade_url' => $this->entitled ? null : route('plan'),
        ];
    }
}
