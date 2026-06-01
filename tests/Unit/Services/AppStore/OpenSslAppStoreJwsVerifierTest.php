<?php

declare(strict_types=1);

namespace Tests\Unit\Services\AppStore;

use App\Exceptions\AppStoreVerificationException;
use App\Services\AppStore\OpenSslAppStoreJwsVerifier;
use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OpenSslAppStoreJwsVerifierTest extends TestCase
{
    #[Test]
    public function it_verifies_a_transaction_signed_by_a_trusted_root(): void
    {
        [$certPem, $privatePem] = $this->selfSignedEcCertificate();

        $jws = JWT::encode(
            ['originalTransactionId' => '2000000000009001', 'productId' => 'pro.monthly'],
            $privatePem,
            'ES256',
            null,
            ['x5c' => [$this->derBase64($certPem)]],
        );

        $transaction = (new OpenSslAppStoreJwsVerifier([$certPem]))->verifyTransaction($jws);

        $this->assertSame('2000000000009001', $transaction->originalTransactionId);
    }

    #[Test]
    public function it_rejects_a_chain_not_anchored_to_a_trusted_root(): void
    {
        [$certPem, $privatePem] = $this->selfSignedEcCertificate();
        [$otherPem] = $this->selfSignedEcCertificate();

        $jws = JWT::encode(['x' => 1], $privatePem, 'ES256', null, ['x5c' => [$this->derBase64($certPem)]]);

        $this->expectException(AppStoreVerificationException::class);
        (new OpenSslAppStoreJwsVerifier([$otherPem]))->verifyTransaction($jws);
    }

    #[Test]
    public function it_rejects_a_non_es256_algorithm(): void
    {
        [$certPem] = $this->selfSignedEcCertificate();
        $jws = $this->unsignedJws(['alg' => 'RS256', 'x5c' => [$this->derBase64($certPem)]], ['x' => 1]);

        $this->expectException(AppStoreVerificationException::class);
        (new OpenSslAppStoreJwsVerifier([$certPem]))->verifyTransaction($jws);
    }

    #[Test]
    public function it_rejects_a_payload_with_no_x5c_chain(): void
    {
        [$certPem] = $this->selfSignedEcCertificate();
        $jws = $this->unsignedJws(['alg' => 'ES256'], ['x' => 1]);

        $this->expectException(AppStoreVerificationException::class);
        (new OpenSslAppStoreJwsVerifier([$certPem]))->verifyTransaction($jws);
    }

    #[Test]
    public function it_rejects_when_no_trusted_root_is_configured(): void
    {
        $this->expectException(AppStoreVerificationException::class);
        (new OpenSslAppStoreJwsVerifier([]))->verifyTransaction('a.b.c');
    }

    /**
     * @return array{0: string, 1: string} [certificate PEM, private key PEM]
     */
    private function selfSignedEcCertificate(): array
    {
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);

        if ($key === false) {
            $this->markTestSkipped('OpenSSL EC key generation is unavailable in this environment.');
        }

        $csr = openssl_csr_new(['commonName' => 'Heartbeat Test Root'], $key, ['digest_alg' => 'sha256']);

        if ($csr === false) {
            $this->markTestSkipped('OpenSSL CSR generation is unavailable in this environment.');
        }

        $x509 = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($x509, $certPem);
        openssl_pkey_export($key, $privatePem);

        return [$certPem, $privatePem];
    }

    private function derBase64(string $certPem): string
    {
        $body = preg_replace('/-----[A-Z ]+-----|\s+/', '', $certPem) ?? '';

        return $body;
    }

    /**
     * Build a structurally valid but unsigned JWS so the header (alg / x5c) is reached before any
     * signature check.
     *
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $payload
     */
    private function unsignedJws(array $header, array $payload): string
    {
        return $this->base64Url($header).'.'.$this->base64Url($payload).'.'.rtrim(strtr(base64_encode('sig'), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function base64Url(array $value): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($value)), '+/', '-_'), '=');
    }
}
