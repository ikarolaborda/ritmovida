<?php

declare(strict_types=1);

namespace App\Services\Push;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;

/**
 * Minimal, dependency-free APNs provider client (token-based / .p8 auth).
 *
 * Builds an ES256 provider JWT with ext-openssl (no third-party JWT library),
 * sends over HTTP/2, and classifies the response so callers know whether a
 * device token is terminally invalid and should be pruned. Every public path
 * is no-throw at the boundary: when push is disabled or no key resolves, sends
 * return a "disabled" result instead of raising.
 */
final class ApnsClient
{
    private const PRODUCTION_HOST = 'api.push.apple.com';

    private const SANDBOX_HOST = 'api.sandbox.push.apple.com';

    /** Apple allows provider-token reuse for 20-60 min; refresh well inside that. */
    private const TOKEN_TTL_SECONDS = 2700;

    /** Terminal token/topic failures — the device row should be removed. */
    private const PRUNABLE_REASONS = [
        'Unregistered',
        'BadDeviceToken',
        'DeviceTokenNotForTopic',
        'TopicDisallowed',
    ];

    /** Provider-token (JWT) failures — bust the cached token and retry once; never prune. */
    private const AUTH_REASONS = [
        'ExpiredProviderToken',
        'InvalidProviderToken',
        'MissingProviderToken',
        'Forbidden',
    ];

    private ?string $memoJwt = null;

    private ?string $memoKey = null;

    public function isActive(): bool
    {
        $config = $this->config();

        return $config['enabled'] === true
            && $this->resolveKey() !== null
            && (string) $config['key_id'] !== ''
            && (string) $config['team_id'] !== ''
            && (string) $config['bundle_id'] !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: int, reason: ?string, prune: bool, disabled: bool}
     */
    public function send(string $deviceToken, array $payload, string $pushType = 'alert', int $priority = 10): array
    {
        if (! $this->isActive()) {
            return ['ok' => false, 'status' => 0, 'reason' => null, 'prune' => false, 'disabled' => true];
        }

        $jwt = $this->jwt();

        if ($jwt === null) {
            return ['ok' => false, 'status' => 0, 'reason' => null, 'prune' => false, 'disabled' => true];
        }

        $response = $this->post($deviceToken, $payload, $pushType, $priority, $jwt);

        if ($this->isAuthFailure($response['status'], $response['reason'])) {
            $this->forgetJwt();
            $retryJwt = $this->jwt();

            if ($retryJwt !== null) {
                $response = $this->post($deviceToken, $payload, $pushType, $priority, $retryJwt);
            }
        }

        $prune = $response['status'] === 410 || in_array($response['reason'], self::PRUNABLE_REASONS, true);

        return [
            'ok' => $response['status'] >= 200 && $response['status'] < 300,
            'status' => $response['status'],
            'reason' => $response['reason'],
            'prune' => $prune,
            'disabled' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, reason: ?string}
     */
    private function post(string $deviceToken, array $payload, string $pushType, int $priority, string $jwt): array
    {
        $config = $this->config();
        $host = $config['environment'] === 'production' ? self::PRODUCTION_HOST : self::SANDBOX_HOST;

        $response = Http::withHeaders([
            'authorization' => 'bearer '.$jwt,
            'apns-topic' => (string) $config['bundle_id'],
            'apns-push-type' => $pushType,
            'apns-priority' => (string) $priority,
        ])
            ->withOptions(['version' => 2.0])
            ->acceptJson()
            ->post('https://'.$host.'/3/device/'.$deviceToken, $payload);

        $reason = $response->successful() ? null : (string) ($response->json('reason') ?? '');

        return ['status' => $response->status(), 'reason' => $reason === '' ? null : $reason];
    }

    private function jwt(): ?string
    {
        $key = $this->resolveKey();

        if ($key === null) {
            return null;
        }

        $cacheKey = $this->cacheKey();

        if ($this->memoJwt !== null && $this->memoKey === $cacheKey) {
            return $this->memoJwt;
        }

        $config = $this->config();

        $jwt = cache()->remember(
            $cacheKey,
            self::TOKEN_TTL_SECONDS,
            fn (): string => $this->signJwt($key, (string) $config['team_id'], (string) $config['key_id']),
        );

        $this->memoJwt = $jwt;
        $this->memoKey = $cacheKey;

        return $jwt;
    }

    private function forgetJwt(): void
    {
        cache()->forget($this->cacheKey());
        $this->memoJwt = null;
        $this->memoKey = null;
    }

    private function signJwt(OpenSSLAsymmetricKey $key, string $teamId, string $keyId): string
    {
        return JWT::encode(['iss' => $teamId, 'iat' => time()], $key, 'ES256', $keyId);
    }

    private function resolveKey(): ?OpenSSLAsymmetricKey
    {
        $config = $this->config();
        $pem = (string) $config['private_key'];

        if ($pem === '') {
            $pem = (string) $this->readKeyFile($config['private_key_path']);
        }

        if ($pem === '') {
            return null;
        }

        if (! str_contains($pem, 'BEGIN')) {
            $decoded = base64_decode($pem, true);

            if ($decoded !== false) {
                $pem = $decoded;
            }
        }

        $key = openssl_pkey_get_private($pem);

        return $key === false ? null : $key;
    }

    private function readKeyFile(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $resolved = str_starts_with($path, '/') ? $path : base_path($path);

        if (! is_readable($resolved)) {
            return null;
        }

        $contents = file_get_contents($resolved);

        return $contents === false ? null : $contents;
    }

    private function isAuthFailure(int $status, ?string $reason): bool
    {
        return $status === 403 || in_array($reason, self::AUTH_REASONS, true);
    }

    private function cacheKey(): string
    {
        $config = $this->config();

        return 'apns:jwt:'.implode(':', [
            (string) $config['team_id'],
            (string) $config['key_id'],
            (string) $config['environment'],
            (string) $config['bundle_id'],
        ]);
    }

    /**
     * @return array{enabled: bool, environment: string, key_id: ?string, team_id: ?string, bundle_id: ?string, private_key: ?string, private_key_path: ?string}
     */
    private function config(): array
    {
        /** @var array{enabled: bool, environment: string, key_id: ?string, team_id: ?string, bundle_id: ?string, private_key: ?string, private_key_path: ?string} $config */
        $config = config('heartbeat.push.apns');

        return $config;
    }
}
