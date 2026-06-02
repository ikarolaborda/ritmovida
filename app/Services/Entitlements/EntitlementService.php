<?php

declare(strict_types=1);

namespace App\Services\Entitlements;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use App\Services\Entitlements\Contracts\EntitlementSource;

/**
 * The single, provider-agnostic entitlement spine. It OR-combines every registered
 * {@see EntitlementSource} (comp, Apple, later Paddle) so the rest of the app asks one question —
 * is this user entitled to "ai"? — regardless of which gateway paid for it.
 *
 * Sources are evaluated in registration order, so the first source in the list wins the reported
 * `source` on a tie; comp is registered first because it outranks any billed entitlement.
 *
 * NOTE (transitional): this spine currently powers plan reflection only. The live API gate
 * {@see EnsureActiveSubscription} still keys off the Apple service alone, so a
 * comped user shows as Pro here but is not yet recognized by that middleware. This divergence is
 * harmless while SUBSCRIPTIONS_ENFORCE is OFF; the middleware is rewired onto this spine in the
 * later Paddle/metering phase, before any web enforcement is enabled.
 */
final class EntitlementService
{
    /**
     * @param  iterable<EntitlementSource>  $sources
     */
    public function __construct(private readonly iterable $sources) {}

    public function hasActiveEntitlement(User $user): bool
    {
        return $this->entitlingSource($user) !== null;
    }

    /**
     * The key of the first source that entitles the user, or null when on the free plan.
     */
    public function entitlementSource(User $user): ?string
    {
        return $this->entitlingSource($user)?->key();
    }

    public function planState(User $user): PlanState
    {
        $source = $this->entitlingSource($user);

        return new PlanState(
            entitled: $source !== null,
            source: $source?->key(),
            enforcementActive: (bool) config('heartbeat.subscriptions.enforce'),
        );
    }

    private function entitlingSource(User $user): ?EntitlementSource
    {
        foreach ($this->sources as $source) {
            if ($source->entitles($user)) {
                return $source;
            }
        }

        return null;
    }
}
