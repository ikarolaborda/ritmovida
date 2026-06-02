<?php

declare(strict_types=1);

namespace App\Services\Entitlements\Sources;

use App\Models\User;
use App\Services\Entitlements\Contracts\EntitlementSource;

/**
 * A manually granted complimentary entitlement, stored as users.subscription_comped_at. Registered
 * first in the source list so a comp outranks any billed entitlement.
 */
final class CompEntitlementSource implements EntitlementSource
{
    public function key(): string
    {
        return 'comp';
    }

    public function entitles(User $user): bool
    {
        return $user->subscription_comped_at !== null;
    }
}
