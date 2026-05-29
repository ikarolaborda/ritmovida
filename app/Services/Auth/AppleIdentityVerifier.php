<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AppleAuthException;

interface AppleIdentityVerifier
{
    /**
     * Verify an Apple identity token and return the identity it asserts.
     *
     * When `$expectedAudience` is given, the token's `aud` must contain exactly that value
     * (and it must be one of the verifier's allowed audiences). This pins a token to its
     * channel — e.g. the web flow requires the Services ID, so an iOS-bundle token cannot be
     * replayed on the web callback. When null, any allowed audience is accepted.
     *
     * @throws AppleAuthException when the token is invalid, expired, has the wrong
     *                            issuer/audience, or its nonce does not match.
     */
    public function verify(string $identityToken, string $rawNonce, ?string $expectedAudience = null): AppleIdentity;
}
