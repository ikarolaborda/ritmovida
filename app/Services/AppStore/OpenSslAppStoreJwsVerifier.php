<?php

declare(strict_types=1);

namespace App\Services\AppStore;

use App\Exceptions\AppStoreVerificationException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * Verifies Apple JWS by validating the `x5c` certificate chain up to a configured trusted Apple
 * Root CA (G3), then verifying the ES256 signature with the leaf certificate's public key. Fails
 * closed: a missing trusted root, an untrusted chain, an expired certificate, or a non-ES256
 * algorithm all reject. Uses only firebase/php-jwt + ext-openssl (no new dependency).
 */
final class OpenSslAppStoreJwsVerifier implements AppStoreJwsVerifier
{
    private const string EXPECTED_ALG = 'ES256';

    /** @var list<string> SHA-256 fingerprints (lowercase hex, no colons) of the trusted Apple roots. */
    private readonly array $trustedRootFingerprints;

    /**
     * @param  list<string>  $trustedRootCertificates  PEM-encoded Apple Root CA certificate(s).
     */
    public function __construct(array $trustedRootCertificates)
    {
        $fingerprints = [];

        foreach ($trustedRootCertificates as $pem) {
            $fingerprint = @openssl_x509_fingerprint($pem, 'sha256');

            if (is_string($fingerprint)) {
                $fingerprints[] = strtolower($fingerprint);
            }
        }

        $this->trustedRootFingerprints = array_values(array_unique($fingerprints));
    }

    public function verifyTransaction(string $signedTransaction): AppStoreTransaction
    {
        return AppStoreTransaction::fromPayload($this->verify($signedTransaction));
    }

    public function verifyNotification(string $signedPayload): AppStoreNotification
    {
        return AppStoreNotification::fromPayload($this->verify($signedPayload));
    }

    /**
     * @return array<string, mixed>
     */
    private function verify(string $jws): array
    {
        if ($this->trustedRootFingerprints === []) {
            throw new AppStoreVerificationException('No trusted Apple root certificate configured.');
        }

        $certificates = $this->certificateChainFromHeader($jws);
        $this->assertChainIsTrusted($certificates);

        $leafPublicKey = openssl_pkey_get_public($certificates[0]);

        if ($leafPublicKey === false) {
            throw new AppStoreVerificationException('Unable to read the leaf certificate public key.');
        }

        $details = openssl_pkey_get_details($leafPublicKey);

        if (! is_array($details) || ! isset($details['key'])) {
            throw new AppStoreVerificationException('Unable to extract the leaf public key.');
        }

        try {
            $payload = JWT::decode($jws, new Key((string) $details['key'], self::EXPECTED_ALG));
        } catch (Throwable $e) {
            throw new AppStoreVerificationException('Invalid App Store JWS signature.', previous: $e);
        }

        return json_decode(json_encode($payload) ?: '[]', true) ?? [];
    }

    /**
     * Read and PEM-normalise the `x5c` chain from the (unverified) JWS header, asserting the
     * algorithm is ES256 first so an attacker can't downgrade or confuse the algorithm.
     *
     * @return list<string> PEM certificates, leaf first.
     */
    private function certificateChainFromHeader(string $jws): array
    {
        $segments = explode('.', $jws);

        if (count($segments) !== 3) {
            throw new AppStoreVerificationException('Malformed JWS.');
        }

        $header = json_decode($this->base64UrlDecode($segments[0]), true);

        if (! is_array($header)) {
            throw new AppStoreVerificationException('Malformed JWS header.');
        }

        if (($header['alg'] ?? null) !== self::EXPECTED_ALG) {
            throw new AppStoreVerificationException('Unexpected JWS algorithm.');
        }

        $x5c = $header['x5c'] ?? null;

        if (! is_array($x5c) || $x5c === []) {
            throw new AppStoreVerificationException('JWS is missing its x5c certificate chain.');
        }

        return array_map(
            fn (mixed $der): string => $this->derToPem((string) $der),
            array_values($x5c),
        );
    }

    /**
     * Verify each chain hop (leaf <- intermediate <- ... <- root), reject expired certificates, and
     * require the chain to terminate at a configured trusted Apple root.
     *
     * @param  list<string>  $certificates
     */
    private function assertChainIsTrusted(array $certificates): void
    {
        $now = time();

        foreach ($certificates as $pem) {
            $parsed = openssl_x509_parse($pem);

            if (! is_array($parsed) || ! isset($parsed['validFrom_time_t'], $parsed['validTo_time_t'])) {
                throw new AppStoreVerificationException('Unparseable certificate in chain.');
            }

            if ($now < (int) $parsed['validFrom_time_t'] || $now > (int) $parsed['validTo_time_t']) {
                throw new AppStoreVerificationException('Certificate in chain is not currently valid.');
            }
        }

        $lastIndex = count($certificates) - 1;

        for ($i = 0; $i < $lastIndex; $i++) {
            $issuerPublicKey = openssl_pkey_get_public($certificates[$i + 1]);

            if ($issuerPublicKey === false || openssl_x509_verify($certificates[$i], $issuerPublicKey) !== 1) {
                throw new AppStoreVerificationException('Broken App Store certificate chain.');
            }
        }

        $rootFingerprint = @openssl_x509_fingerprint($certificates[$lastIndex], 'sha256');

        if (! is_string($rootFingerprint) || ! in_array(strtolower($rootFingerprint), $this->trustedRootFingerprints, true)) {
            throw new AppStoreVerificationException('App Store certificate chain is not anchored to a trusted Apple root.');
        }
    }

    private function derToPem(string $der): string
    {
        $body = chunk_split(base64_encode(base64_decode($der, true) ?: $der), 64, "\n");

        return "-----BEGIN CERTIFICATE-----\n".$body."-----END CERTIFICATE-----\n";
    }

    private function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'), true) ?: '';
    }
}
