<?php

declare(strict_types=1);

namespace Tests\Support\AppStore;

use App\Services\AppStore\AppStoreJwsVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Builds the base64(json) blobs the {@see FakeAppStoreJwsVerifier} decodes, and binds the fake into
 * the container. Keeps subscription tests free of real Apple cryptography.
 */
trait BuildsAppStorePayloads
{
    protected function fakeAppStoreVerifier(): FakeAppStoreJwsVerifier
    {
        $fake = new FakeAppStoreJwsVerifier;
        $this->app->instance(AppStoreJwsVerifier::class, $fake);

        return $fake;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function signedTransaction(array $overrides = []): string
    {
        $now = CarbonImmutable::now();

        return $this->encode(array_merge([
            'transactionId' => '2000000000000001',
            'originalTransactionId' => '2000000000000001',
            'productId' => 'aerolambda.tech.heartbeatapp.pro.monthly',
            'environment' => 'Sandbox',
            'signedDate' => $now->getTimestampMs(),
            'purchaseDate' => $now->getTimestampMs(),
            'expiresDate' => $now->addMonth()->getTimestampMs(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function signedNotification(string $type, ?string $signedTransactionInfo, array $overrides = []): string
    {
        $now = CarbonImmutable::now();

        $payload = array_merge([
            'notificationUUID' => (string) Str::uuid(),
            'notificationType' => $type,
            'subtype' => null,
            'signedDate' => $now->getTimestampMs(),
            'data' => [
                'bundleId' => 'aerolambda.tech.heartbeatapp',
                'environment' => 'Sandbox',
                'signedTransactionInfo' => $signedTransactionInfo,
            ],
        ], $overrides);

        return $this->encode($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        return base64_encode((string) json_encode($payload));
    }
}
