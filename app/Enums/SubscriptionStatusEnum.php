<?php

declare(strict_types=1);

namespace App\Enums;

enum SubscriptionStatusEnum: string
{
    case Active = 'active';
    case InGrace = 'in_grace';
    case BillingRetry = 'billing_retry';
    case Expired = 'expired';
    case Revoked = 'revoked';
    case Refunded = 'refunded';

    /**
     * Whether this status currently grants the paid entitlement. Grace keeps access during
     * Apple's billing-grace courtesy window; billing retry (grace already elapsed) does not.
     */
    public function isEntitled(): bool
    {
        return $this === self::Active || $this === self::InGrace;
    }

    /**
     * Terminal-but-recoverable states: a fresh purchase or renewal moves the subscription back
     * to Active, so these are never treated as immutable.
     */
    public function isTerminal(): bool
    {
        return $this === self::Expired || $this === self::Revoked || $this === self::Refunded;
    }
}
