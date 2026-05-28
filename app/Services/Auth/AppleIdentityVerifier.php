<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AppleAuthException;

interface AppleIdentityVerifier
{
    /**
     * Verify an Apple identity token and return the identity it asserts.
     *
     * @throws AppleAuthException when the token is invalid, expired, has the wrong
     *                            issuer/audience, or its nonce does not match.
     */
    public function verify(string $identityToken, string $rawNonce): AppleIdentity;
}
