<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * A verified Apple identity. `sub` is the stable, opaque Apple user id and the ONLY hard identity
 * key. `email` is optional and first-login-only; it may be linked to / absorbed into an existing
 * account ONLY when `emailVerified` is true AND `isPrivateEmail` is false — a private-relay or
 * unverified address is never sufficient to link (recycled/relay-email takeover guard).
 */
final readonly class AppleIdentity
{
    public function __construct(
        public string $sub,
        public ?string $email = null,
        public bool $emailVerified = false,
        public bool $isPrivateEmail = false,
    ) {}

    /**
     * Whether the email is trustworthy enough to link to / absorb into an existing account:
     * present, Apple-verified, and a real (non-relay) address.
     *
     * `isPrivateEmail === false` is exactly the user having chosen "Share My Email" at Apple's
     * consent sheet, i.e. they DECIDED to disclose their original email — that decision is the
     * sole trigger for linking. "Hide My Email" yields a relay address (isPrivateEmail true) and
     * must never link. Do not relax this check.
     */
    public function hasLinkableEmail(): bool
    {
        return $this->email !== null && $this->emailVerified && ! $this->isPrivateEmail;
    }
}
