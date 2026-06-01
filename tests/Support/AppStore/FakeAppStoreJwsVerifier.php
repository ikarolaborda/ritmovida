<?php

declare(strict_types=1);

namespace Tests\Support\AppStore;

use App\Exceptions\AppStoreVerificationException;
use App\Services\AppStore\AppStoreJwsVerifier;
use App\Services\AppStore\AppStoreNotification;
use App\Services\AppStore\AppStoreTransaction;

/**
 * Test verifier that treats a "signed" blob as base64(json) of the decoded payload, so feature
 * tests can exercise the projection + endpoints without real Apple certificates or a network call.
 * `$rejectAll` simulates a signature/chain failure.
 */
final class FakeAppStoreJwsVerifier implements AppStoreJwsVerifier
{
    public bool $rejectAll = false;

    public function verifyTransaction(string $signedTransaction): AppStoreTransaction
    {
        return AppStoreTransaction::fromPayload($this->decode($signedTransaction));
    }

    public function verifyNotification(string $signedPayload): AppStoreNotification
    {
        return AppStoreNotification::fromPayload($this->decode($signedPayload));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $signed): array
    {
        if ($this->rejectAll) {
            throw new AppStoreVerificationException('Rejected by fake verifier.');
        }

        $json = base64_decode($signed, true);
        $data = $json !== false ? json_decode($json, true) : null;

        if (! is_array($data)) {
            throw new AppStoreVerificationException('Unparseable fake payload.');
        }

        return $data;
    }
}
