<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * A verified Apple identity. `sub` is the stable, opaque Apple user id and the ONLY identity
 * key; `email` is optional, first-login-only, and may be an Apple private-relay address — never
 * treat it as an identity or as a guaranteed-deliverable contact address.
 */
final readonly class AppleIdentity
{
    public function __construct(
        public string $sub,
        public ?string $email = null,
    ) {}
}
