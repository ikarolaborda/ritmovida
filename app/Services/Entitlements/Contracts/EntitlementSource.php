<?php

declare(strict_types=1);

namespace App\Services\Entitlements\Contracts;

use App\Models\User;

/**
 * One provider of the paid "ai" entitlement (comp grant, Apple StoreKit, Paddle, …). The
 * provider-agnostic EntitlementService OR-combines every registered source so the rest of the app
 * asks a single question — "is this user entitled?" — without knowing which gateway paid for it.
 */
interface EntitlementSource
{
    /**
     * A stable machine key for this source ("comp", "apple", "paddle"), surfaced in the plan state
     * so the UI/ops can tell where an entitlement came from.
     */
    public function key(): string;

    /**
     * Whether this source currently grants the user an active entitlement.
     */
    public function entitles(User $user): bool;
}
