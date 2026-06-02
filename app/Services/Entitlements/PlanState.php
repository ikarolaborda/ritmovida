<?php

declare(strict_types=1);

namespace App\Services\Entitlements;

/**
 * Immutable snapshot of a user's plan as the web UI should render it. Provider-agnostic: `source`
 * names which gateway granted the entitlement (comp/apple/paddle) or null when on the free plan.
 */
final readonly class PlanState
{
    public function __construct(
        public bool $entitled,
        public ?string $source,
        public bool $enforcementActive,
    ) {}

    /**
     * The human label for the current plan. "Pro" whenever entitled; otherwise "Free".
     */
    public function planName(): string
    {
        return $this->entitled ? 'Pro' : 'Free';
    }

    public function isComped(): bool
    {
        return $this->source === 'comp';
    }
}
