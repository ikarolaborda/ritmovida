<?php

declare(strict_types=1);

namespace App\Services\AppStore;

use App\Exceptions\AppStoreVerificationException;

/**
 * Verifies Apple-signed JWS (App Store Server API transactions + App Store Server Notifications v2)
 * and returns their decoded payloads. Apple's signatures use ES256 with an `x5c` certificate chain
 * terminating at the Apple Root CA — implementations MUST validate that chain, never just the
 * signature. Behind an interface so tests inject a fake without reaching Apple or shipping real certs.
 */
interface AppStoreJwsVerifier
{
    /**
     * @throws AppStoreVerificationException when the signature, chain, or structure is invalid.
     */
    public function verifyTransaction(string $signedTransaction): AppStoreTransaction;

    /**
     * @throws AppStoreVerificationException when the signature, chain, or structure is invalid.
     */
    public function verifyNotification(string $signedPayload): AppStoreNotification;
}
