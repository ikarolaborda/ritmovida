<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * The single quota decision point, callable from both the web Volt surfaces and the API controllers.
 *
 * Entitled users (comp / Apple / later Paddle, via the provider-agnostic {@see EntitlementService})
 * are unlimited. Everyone else is held to the monthly free-tier limit for the feature's pool. The
 * decision only ever blocks when {@see QuotaDecision::shouldBlock()} — i.e. enforcement is on — so it
 * is safe to evaluate (and record) on every call during the observe-only rollout.
 */
final class EnsureAiQuota
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly FeatureUsageService $usage,
    ) {}

    public function evaluate(User $user, AiFeatureEnum $feature): QuotaDecision
    {
        $enforcementActive = (bool) config('heartbeat.subscriptions.enforce');

        try {
            $entitled = $this->entitlements->hasActiveEntitlement($user);
        } catch (\Throwable $exception) {
            // Never block because the entitlement lookup itself failed — fail open, like the gate.
            report($exception);

            return new QuotaDecision(
                allowed: true,
                reason: 'lookup_failed',
                limit: null,
                used: 0,
                remaining: null,
                entitled: false,
                enforcementActive: $enforcementActive,
                feature: $feature,
                resetAt: $this->usage->resetAt(),
            );
        }

        if ($entitled) {
            // Paid users are NOT unlimited — they are held to a generous fair-use cap that bounds the
            // token-cost tail without touching normal use. Same block-only-when-enforced semantics as
            // the free tier, so it stays inert during the observe-only rollout.
            $paidLimit = $feature->paidLimit();
            $paidUsed = $this->usage->countThisPeriod($user, $feature);
            $withinCap = $paidUsed < $paidLimit;

            return new QuotaDecision(
                allowed: $withinCap,
                reason: $withinCap ? 'entitled' : 'paid_quota_exceeded',
                limit: $paidLimit,
                used: $paidUsed,
                remaining: max(0, $paidLimit - $paidUsed),
                entitled: true,
                enforcementActive: $enforcementActive,
                feature: $feature,
                resetAt: $this->usage->resetAt(),
            );
        }

        $limit = $feature->freeLimit();
        $used = $this->usage->countThisPeriod($user, $feature);
        $allowed = $used < $limit;

        return new QuotaDecision(
            allowed: $allowed,
            reason: $allowed ? 'within_quota' : 'quota_exceeded',
            limit: $limit,
            used: $used,
            remaining: max(0, $limit - $used),
            entitled: false,
            enforcementActive: $enforcementActive,
            feature: $feature,
            resetAt: $this->usage->resetAt(),
        );
    }

    /**
     * Record a successful input-driven use (meal/workout). Dedupes a double-click/retry of the same
     * input within a short window via the fingerprint; never throws into the caller.
     */
    public function recordInput(User $user, AiFeatureEnum $feature, string $input): void
    {
        $this->usage->recordUsage($user, $feature, $this->usage->retryFingerprint($feature, $user, $input));
    }

    /**
     * Record a successful coach turn, keyed to the user message answered so a reconnect/retry of the
     * same turn records once; never throws into the caller.
     */
    public function recordTurn(User $user, AiFeatureEnum $feature, int|string $turnId): void
    {
        $this->usage->recordUsage($user, $feature, $this->usage->turnFingerprint($feature, $turnId));
    }
}
