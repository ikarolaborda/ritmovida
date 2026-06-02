<?php

declare(strict_types=1);

namespace App\Services\Entitlements\Sources;

use App\Models\User;
use App\Services\Entitlements\Contracts\EntitlementSource;
use Throwable;

/**
 * The web (Paddle/Cashier) billing entitlement. Registered last so it only ever ADDS entitlement to
 * the OR-combined spine — it can never de-entitle a comped or Apple-subscribed user.
 *
 * Reads Cashier's `subscribed()` (valid = active/trialing/grace) defensively: any failure in the
 * billing layer yields false rather than propagating, so a misconfigured or half-built Paddle setup
 * cannot crash plan reflection or the gate during the staged rollout.
 */
final class PaddleEntitlementSource implements EntitlementSource
{
    public function key(): string
    {
        return 'paddle';
    }

    public function entitles(User $user): bool
    {
        try {
            return $user->subscribed();
        } catch (Throwable) {
            return false;
        }
    }
}
