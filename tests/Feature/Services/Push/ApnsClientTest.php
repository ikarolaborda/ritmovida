<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Push;

use App\Services\Push\ApnsClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApnsClientTest extends TestCase
{
    private string $publicKeyPem = '';

    protected function setUp(): void
    {
        parent::setUp();

        // The JWT cache key is intentionally stable (one key per app); flush so
        // each test's ephemeral key signs its own token instead of reusing a
        // prior test's cached JWT.
        Cache::flush();
    }

    #[Test]
    public function it_does_not_send_when_disabled(): void
    {
        Http::fake();
        $this->configurePush(['enabled' => false]);

        $result = app(ApnsClient::class)->send('abc123', ['aps' => ['alert' => 'hi']]);

        $this->assertTrue($result['disabled']);
        $this->assertFalse($result['ok']);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_does_not_send_when_no_key_resolves(): void
    {
        Http::fake();
        $this->configurePush(['private_key' => null, 'private_key_path' => null]);

        $result = app(ApnsClient::class)->send('abc123', ['aps' => ['alert' => 'hi']]);

        $this->assertTrue($result['disabled']);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_sends_to_the_sandbox_host_with_the_correct_request_shape(): void
    {
        Http::fake(['api.sandbox.push.apple.com/*' => Http::response('', 200)]);
        $this->configurePush(['environment' => 'sandbox']);

        $result = app(ApnsClient::class)->send('device-token-xyz', [
            'aps' => ['alert' => ['title' => 'Hi', 'body' => 'There']],
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(200, $result['status']);

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://api.sandbox.push.apple.com/3/device/device-token-xyz'
                && $request->hasHeader('apns-topic', 'aerolambda.tech.heartbeatapp')
                && $request->hasHeader('apns-push-type', 'alert')
                && str_starts_with((string) $request->header('authorization')[0], 'bearer ')
                && $request['aps']['alert']['title'] === 'Hi'
                && $request['aps']['alert']['body'] === 'There';
        });
    }

    #[Test]
    public function it_sends_to_the_production_host_in_the_production_environment(): void
    {
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        $this->configurePush(['environment' => 'production']);

        app(ApnsClient::class)->send('dt', ['aps' => ['alert' => 'hi']]);

        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://api.push.apple.com/3/device/'));
    }

    #[Test]
    public function it_builds_a_verifiable_es256_provider_jwt(): void
    {
        Http::fake(['api.sandbox.push.apple.com/*' => Http::response('', 200)]);
        $this->configurePush();

        app(ApnsClient::class)->send('dt', ['aps' => ['alert' => 'hi']]);

        $jwt = null;
        Http::assertSent(function ($request) use (&$jwt): bool {
            $jwt = substr((string) $request->header('authorization')[0], strlen('bearer '));

            return true;
        });

        $this->assertNotNull($jwt);
        [$header64, $claims64, $sig64] = explode('.', (string) $jwt);

        $header = json_decode($this->base64UrlDecode($header64), true);
        $claims = json_decode($this->base64UrlDecode($claims64), true);
        $signature = $this->base64UrlDecode($sig64);

        $this->assertSame('ES256', $header['alg']);
        $this->assertSame('H64GLTPARA', $header['kid']);
        $this->assertSame('5CTFTMBYWZ', $claims['iss']);
        $this->assertIsInt($claims['iat']);
        $this->assertSame(64, strlen($signature), 'ES256 JOSE signature must be 64 raw bytes.');

        $verified = openssl_verify(
            $header64.'.'.$claims64,
            $this->joseToDer($signature),
            $this->publicKeyPem,
            OPENSSL_ALGO_SHA256,
        );
        $this->assertSame(1, $verified, 'The provider JWT signature must verify against the public key.');
    }

    #[Test]
    public function it_flags_prune_on_a_410_unregistered_response(): void
    {
        Http::fake(['api.sandbox.push.apple.com/*' => Http::response(['reason' => 'Unregistered'], 410)]);
        $this->configurePush();

        $result = app(ApnsClient::class)->send('dt', ['aps' => ['alert' => 'hi']]);

        $this->assertFalse($result['ok']);
        $this->assertTrue($result['prune']);
        $this->assertSame('Unregistered', $result['reason']);
    }

    #[Test]
    public function it_flags_prune_on_a_bad_device_token_reason(): void
    {
        Http::fake(['api.sandbox.push.apple.com/*' => Http::response(['reason' => 'BadDeviceToken'], 400)]);
        $this->configurePush();

        $result = app(ApnsClient::class)->send('dt', ['aps' => ['alert' => 'hi']]);

        $this->assertTrue($result['prune']);
    }

    #[Test]
    public function it_does_not_prune_on_transient_failures(): void
    {
        Http::fake(['api.sandbox.push.apple.com/*' => Http::response(['reason' => 'TooManyRequests'], 429)]);
        $this->configurePush();

        $result = app(ApnsClient::class)->send('dt', ['aps' => ['alert' => 'hi']]);

        $this->assertFalse($result['ok']);
        $this->assertFalse($result['prune']);
    }

    #[Test]
    public function it_busts_the_jwt_and_retries_once_on_a_provider_token_failure(): void
    {
        Http::fakeSequence('api.sandbox.push.apple.com/*')
            ->push(['reason' => 'ExpiredProviderToken'], 403)
            ->push('', 200);
        $this->configurePush();

        $result = app(ApnsClient::class)->send('dt', ['aps' => ['alert' => 'hi']]);

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['prune']);
        Http::assertSentCount(2);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function configurePush(array $overrides = []): void
    {
        if ($this->publicKeyPem === '') {
            $this->generateKey();
        }

        config(['heartbeat.push.apns' => array_merge([
            'enabled' => true,
            'environment' => 'sandbox',
            'key_id' => 'H64GLTPARA',
            'team_id' => '5CTFTMBYWZ',
            'bundle_id' => 'aerolambda.tech.heartbeatapp',
            'private_key' => $this->privateKeyPem(),
            'private_key_path' => null,
        ], $overrides)]);
    }

    private function generateKey(): void
    {
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);

        openssl_pkey_export($key, $privatePem);
        $this->cachedPrivateKey = $privatePem;
        $this->publicKeyPem = openssl_pkey_get_details($key)['key'];
    }

    private string $cachedPrivateKey = '';

    private function privateKeyPem(): string
    {
        return $this->cachedPrivateKey;
    }

    private function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }

    private function joseToDer(string $signature): string
    {
        $encodeInteger = function (string $value): string {
            $value = ltrim($value, "\x00");

            if ((ord($value[0]) & 0x80) !== 0) {
                $value = "\x00".$value;
            }

            return "\x02".chr(strlen($value)).$value;
        };

        $sequence = $encodeInteger(substr($signature, 0, 32)).$encodeInteger(substr($signature, 32, 32));

        return "\x30".chr(strlen($sequence)).$sequence;
    }
}
