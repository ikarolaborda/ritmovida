<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AppleAuthException;
use Closure;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final class FirebaseAppleIdentityVerifier implements AppleIdentityVerifier
{
    private const string ISSUER = 'https://appleid.apple.com';

    private const string KEYS_URL = 'https://appleid.apple.com/auth/keys';

    private const string KEYS_CACHE_KEY = 'apple.jwks';

    /** @var Closure(bool): array<string, Key> */
    private readonly Closure $keyResolver;

    /** @var list<string> */
    private readonly array $allowedAudiences;

    /**
     * @param  string|list<string>  $allowedAudiences  Every audience this verifier accepts —
     *                                                 the iOS bundle id and/or the web Services id.
     * @param  (Closure(bool): array<string, Key>)|null  $keyResolver  Resolves the Apple signing
     *                                                                 keys; injectable so tests can
     *                                                                 supply a known key without
     *                                                                 reaching the network.
     */
    public function __construct(
        string|array $allowedAudiences,
        ?Closure $keyResolver = null,
    ) {
        $this->allowedAudiences = array_values(array_filter(
            is_array($allowedAudiences) ? $allowedAudiences : [$allowedAudiences],
            static fn (string $audience): bool => $audience !== '',
        ));

        $this->keyResolver = $keyResolver ?? $this->defaultKeyResolver();
    }

    public function verify(string $identityToken, string $rawNonce, ?string $expectedAudience = null): AppleIdentity
    {
        $payload = $this->decode($identityToken);

        if (($payload->iss ?? null) !== self::ISSUER) {
            throw new AppleAuthException('Unexpected Apple token issuer.');
        }

        if (! $this->audienceMatches($payload->aud ?? null, $expectedAudience)) {
            throw new AppleAuthException('Apple token audience mismatch.');
        }

        // The app sends SHA-256(rawNonce) to Apple, which echoes it in the `nonce` claim; we hash
        // the raw nonce the client sent us and compare in constant time to block replay.
        $presentedNonce = isset($payload->nonce) ? (string) $payload->nonce : '';

        if (! hash_equals(hash('sha256', $rawNonce), $presentedNonce)) {
            throw new AppleAuthException('Apple token nonce mismatch.');
        }

        $sub = (string) ($payload->sub ?? '');

        if ($sub === '') {
            throw new AppleAuthException('Apple token missing subject.');
        }

        $email = isset($payload->email) ? (string) $payload->email : null;

        return new AppleIdentity(
            sub: $sub,
            email: $email,
            emailVerified: $this->claimIsTrue($payload->email_verified ?? null),
            isPrivateEmail: $this->claimIsTrue($payload->is_private_email ?? null),
        );
    }

    /**
     * Apple ships `email_verified` / `is_private_email` as JSON strings ("true"/"false"), not
     * booleans (per Apple's own token example). Treat anything that isn't an explicit true/"true"
     * as false so a missing or malformed claim can never be read as "verified".
     */
    private function claimIsTrue(mixed $value): bool
    {
        return $value === true || $value === 'true';
    }

    private function decode(string $identityToken): object
    {
        try {
            return JWT::decode($identityToken, ($this->keyResolver)(false));
        } catch (Throwable) {
            // Tolerate Apple key rotation: refresh the keys and retry once before giving up.
            try {
                return JWT::decode($identityToken, ($this->keyResolver)(true));
            } catch (Throwable $e) {
                throw new AppleAuthException('Invalid Apple identity token.', previous: $e);
            }
        }
    }

    /**
     * The token's audience must overlap the allowed set. When the caller pins an expected
     * audience (channel separation), the token must carry exactly that value too — so a token
     * minted for one channel (e.g. the iOS bundle id) is rejected on another (the web Services id).
     */
    private function audienceMatches(string|array|null $aud, ?string $expectedAudience): bool
    {
        $presented = array_values(array_filter(
            is_array($aud) ? $aud : [$aud],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));

        if ($expectedAudience !== null) {
            return in_array($expectedAudience, $this->allowedAudiences, true)
                && in_array($expectedAudience, $presented, true);
        }

        return array_intersect($this->allowedAudiences, $presented) !== [];
    }

    /**
     * @return Closure(bool): array<string, Key>
     */
    private function defaultKeyResolver(): Closure
    {
        return function (bool $forceRefresh): array {
            if ($forceRefresh) {
                Cache::forget(self::KEYS_CACHE_KEY);
            }

            $jwks = Cache::remember(
                self::KEYS_CACHE_KEY,
                now()->addHours(12),
                fn (): array => Http::acceptJson()->get(self::KEYS_URL)->throw()->json(),
            );

            // Pinning RS256 prevents an algorithm-confusion attack from a forged JWK 'alg'.
            return JWK::parseKeySet($jwks, 'RS256');
        };
    }
}
