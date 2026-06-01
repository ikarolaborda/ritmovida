<?php

declare(strict_types=1);

namespace App\Services\AppStore;

use Carbon\CarbonImmutable;

/**
 * A verified, decoded App Store Server Notification v2 (`ResponseBodyV2DecodedPayload`). The
 * embedded `signedTransactionInfo` / `signedRenewalInfo` are themselves JWS and must be verified
 * separately before their claims are trusted.
 */
final readonly class AppStoreNotification
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $notificationUuid,
        public string $notificationType,
        public ?string $subtype,
        public CarbonImmutable $signedDate,
        public ?string $signedTransactionInfo,
        public ?string $signedRenewalInfo,
        public ?string $bundleId,
        public ?string $environment,
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  Decoded JWS claims.
     */
    public static function fromPayload(array $payload): self
    {
        /** @var array<string, mixed> $data */
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        return new self(
            notificationUuid: (string) ($payload['notificationUUID'] ?? ''),
            notificationType: (string) ($payload['notificationType'] ?? ''),
            subtype: isset($payload['subtype']) ? (string) $payload['subtype'] : null,
            signedDate: isset($payload['signedDate']) && is_numeric($payload['signedDate'])
                ? CarbonImmutable::createFromTimestampMs((int) $payload['signedDate'])
                : CarbonImmutable::now(),
            signedTransactionInfo: isset($data['signedTransactionInfo']) ? (string) $data['signedTransactionInfo'] : null,
            signedRenewalInfo: isset($data['signedRenewalInfo']) ? (string) $data['signedRenewalInfo'] : null,
            bundleId: isset($data['bundleId']) ? (string) $data['bundleId'] : null,
            environment: isset($data['environment']) ? (string) $data['environment'] : null,
            raw: $payload,
        );
    }
}
