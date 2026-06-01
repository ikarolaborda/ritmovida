<?php

declare(strict_types=1);

namespace App\Services\AppStore;

use Carbon\CarbonImmutable;

/**
 * A verified, decoded App Store `JWSTransactionDecodedPayload`. Constructed only by a verifier
 * after the signature + certificate chain have been validated, so callers may treat every field
 * as Apple-asserted truth.
 */
final readonly class AppStoreTransaction
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $originalTransactionId,
        public string $transactionId,
        public string $productId,
        public string $environment,
        public CarbonImmutable $signedDate,
        public CarbonImmutable $purchaseDate,
        public ?CarbonImmutable $expiresDate,
        public ?CarbonImmutable $revocationDate,
        public ?int $revocationReason,
        public ?string $appAccountToken,
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  Decoded JWS claims.
     */
    public static function fromPayload(array $payload): self
    {
        return new self(
            originalTransactionId: (string) ($payload['originalTransactionId'] ?? ''),
            transactionId: (string) ($payload['transactionId'] ?? ''),
            productId: (string) ($payload['productId'] ?? ''),
            environment: (string) ($payload['environment'] ?? 'Production'),
            signedDate: self::millisToDate($payload['signedDate'] ?? null) ?? CarbonImmutable::now(),
            purchaseDate: self::millisToDate($payload['purchaseDate'] ?? null) ?? CarbonImmutable::now(),
            expiresDate: self::millisToDate($payload['expiresDate'] ?? null),
            revocationDate: self::millisToDate($payload['revocationDate'] ?? null),
            revocationReason: isset($payload['revocationReason']) ? (int) $payload['revocationReason'] : null,
            appAccountToken: isset($payload['appAccountToken']) ? (string) $payload['appAccountToken'] : null,
            raw: $payload,
        );
    }

    public function isRevoked(): bool
    {
        return $this->revocationDate !== null;
    }

    private static function millisToDate(mixed $millis): ?CarbonImmutable
    {
        if (! is_numeric($millis)) {
            return null;
        }

        return CarbonImmutable::createFromTimestampMs((int) $millis);
    }
}
