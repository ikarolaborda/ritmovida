<?php

declare(strict_types=1);

namespace App\Services\Entitlements\Sources;

use App\Models\User;
use App\Services\AppStore\EntitlementService as AppleEntitlementService;
use App\Services\Entitlements\Contracts\EntitlementSource;

/**
 * Bridges the existing Apple StoreKit2 projection into the provider-agnostic spine. The Apple
 * service stays the sole owner of Apple-signed subscription state; this adapter only reads it, so
 * the multi-provider decision point never grows Apple-specific logic.
 */
final class AppleEntitlementSource implements EntitlementSource
{
    public function __construct(private readonly AppleEntitlementService $apple) {}

    public function key(): string
    {
        return 'apple';
    }

    public function entitles(User $user): bool
    {
        return $this->apple->hasActiveEntitlement($user);
    }
}
