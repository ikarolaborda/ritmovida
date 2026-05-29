<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Auth;

use App\Exceptions\AppleAuthException;
use App\Services\Auth\FirebaseAppleIdentityVerifier;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FirebaseAppleIdentityVerifierTest extends TestCase
{
    private string $privateKey;

    private Key $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export($resource, $privateKey);
        $this->privateKey = (string) $privateKey;
        $this->publicKey = new Key((string) openssl_pkey_get_details($resource)['key'], 'RS256');
    }

    #[Test]
    public function it_returns_the_identity_for_a_valid_token(): void
    {
        $identity = $this->verifier()->verify($this->token(), 'raw-nonce');

        $this->assertSame('000123.abc', $identity->sub);
        $this->assertSame('user@example.com', $identity->email);
    }

    #[Test]
    public function it_accepts_an_audience_array_that_contains_the_client_id(): void
    {
        $identity = $this->verifier()->verify($this->token(['aud' => ['test.bundle', 'other.app']]), 'raw-nonce');

        $this->assertSame('000123.abc', $identity->sub);
    }

    #[Test]
    public function it_rejects_a_wrong_audience(): void
    {
        $this->expectException(AppleAuthException::class);

        $this->verifier()->verify($this->token(['aud' => 'someone.else']), 'raw-nonce');
    }

    #[Test]
    public function it_rejects_a_wrong_issuer(): void
    {
        $this->expectException(AppleAuthException::class);

        $this->verifier()->verify($this->token(['iss' => 'https://evil.example']), 'raw-nonce');
    }

    #[Test]
    public function it_rejects_a_nonce_mismatch(): void
    {
        $this->expectException(AppleAuthException::class);

        $this->verifier()->verify($this->token(), 'a-different-nonce');
    }

    #[Test]
    public function it_rejects_an_expired_token(): void
    {
        $this->expectException(AppleAuthException::class);

        $this->verifier()->verify($this->token(['exp' => time() - 10, 'iat' => time() - 3600]), 'raw-nonce');
    }

    #[Test]
    public function it_rejects_a_token_without_a_subject(): void
    {
        $this->expectException(AppleAuthException::class);

        $this->verifier()->verify($this->token(['sub' => '']), 'raw-nonce');
    }

    #[Test]
    public function it_pins_to_the_expected_audience_and_rejects_another_allowed_one(): void
    {
        // A verifier may accept several audiences (iOS bundle + web Services id), but when a caller
        // pins one, a token minted for the other allowed audience must NOT be accepted — this is the
        // channel separation that stops an iOS token being replayed on the web callback.
        $verifier = new FirebaseAppleIdentityVerifier(
            ['test.bundle', 'test.web'],
            fn (bool $forceRefresh): array => ['testkid' => $this->publicKey],
        );

        $iosToken = $this->token(['aud' => 'test.bundle']);

        $this->assertSame('000123.abc', $verifier->verify($iosToken, 'raw-nonce', 'test.bundle')->sub);

        $this->expectException(AppleAuthException::class);
        $verifier->verify($iosToken, 'raw-nonce', 'test.web');
    }

    #[Test]
    public function it_parses_apples_string_email_verified_and_is_private_email_claims(): void
    {
        // Apple ships these as JSON strings, not booleans (per Apple's own token example).
        $verified = $this->verifier()->verify(
            $this->token(['email_verified' => 'true', 'is_private_email' => 'false']),
            'raw-nonce',
        );
        $this->assertTrue($verified->emailVerified);
        $this->assertFalse($verified->isPrivateEmail);
        $this->assertTrue($verified->hasLinkableEmail());

        $relay = $this->verifier()->verify(
            $this->token(['email_verified' => 'false', 'is_private_email' => 'true']),
            'raw-nonce',
        );
        $this->assertFalse($relay->emailVerified);
        $this->assertTrue($relay->isPrivateEmail);
        $this->assertFalse($relay->hasLinkableEmail());
    }

    private function verifier(): FirebaseAppleIdentityVerifier
    {
        return new FirebaseAppleIdentityVerifier(
            'test.bundle',
            fn (bool $forceRefresh): array => ['testkid' => $this->publicKey],
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function token(array $overrides = [], string $rawNonce = 'raw-nonce'): string
    {
        $payload = array_merge([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'test.bundle',
            'exp' => time() + 3600,
            'iat' => time(),
            'sub' => '000123.abc',
            'email' => 'user@example.com',
            'nonce' => hash('sha256', $rawNonce),
        ], $overrides);

        return JWT::encode($payload, $this->privateKey, 'RS256', 'testkid');
    }
}
