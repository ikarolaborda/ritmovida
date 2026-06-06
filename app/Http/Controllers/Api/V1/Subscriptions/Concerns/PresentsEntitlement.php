<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscriptions\Concerns;

use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;

trait PresentsEntitlement
{
    /**
     * The wire shape the iOS client reads to decide whether to unlock AI features. `entitled` is the
     * only field gating logic should trust: it comes from the provider-agnostic spine (comp + Apple +
     * Paddle OR-combined), so a web Paddle subscriber reads entitled on mobile. The remaining fields
     * are Apple-subscription display metadata only — null for a Paddle-only user, never a gating signal.
     *
     * @return array<string, mixed>
     */
    protected function presentEntitlement(EntitlementService $entitlements, User $user, ?Subscription $subscription): array
    {
        return [
            'entitled' => $entitlements->hasActiveEntitlement($user),
            'status' => $subscription?->status->value,
            'product_id' => $subscription?->product_id,
            'current_period_end' => $subscription?->current_period_end?->toIso8601String(),
            'environment' => $subscription?->environment,
        ];
    }
}
