<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Fans a single alert out to all of a user's registered devices and prunes the
 * specific device tokens that APNs reports as terminally invalid.
 */
final class PushNotifier
{
    public function __construct(private readonly ApnsClient $apns) {}

    /**
     * @param  array<string, mixed>  $data  custom (non-`aps`) payload keys
     * @return list<array{device_token_id: int, ok: bool, status: int, reason: ?string, pruned: bool}>
     */
    public function notify(User $user, string $title, string $body, array $data = []): array
    {
        return $this->deliver($user, $this->payload($title, $body, $data), 'alert', 10);
    }

    /**
     * Content-available (silent) push: wakes the app in the background with no UI.
     * Used by the end-of-day Apple Watch import trigger. APNs requires a background
     * push to use the 'background' push type and priority 5.
     *
     * @param  array<string, mixed>  $data  custom (non-`aps`) payload keys
     * @return list<array{device_token_id: int, ok: bool, status: int, reason: ?string, pruned: bool}>
     */
    public function notifySilent(User $user, array $data = []): array
    {
        return $this->deliver($user, $this->silentPayload($data), 'background', 5);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{device_token_id: int, ok: bool, status: int, reason: ?string, pruned: bool}>
     */
    private function deliver(User $user, array $payload, string $pushType, int $priority): array
    {
        if (! $this->apns->isActive()) {
            return [];
        }

        $results = [];

        foreach ($user->deviceTokens()->get() as $deviceToken) {
            $result = $this->apns->send($deviceToken->token, $payload, $pushType, $priority);

            if ($result['disabled']) {
                break;
            }

            $pruned = $result['prune'];

            if ($pruned) {
                $deviceToken->delete();
                Log::info('push.token_pruned', [
                    'user_id' => $user->id,
                    'device_token_id' => $deviceToken->id,
                    'reason' => $result['reason'],
                ]);
            } elseif ($result['ok']) {
                $deviceToken->forceFill(['last_used_at' => now()])->save();
            } else {
                Log::warning('push.send_failed', [
                    'user_id' => $user->id,
                    'device_token_id' => $deviceToken->id,
                    'status' => $result['status'],
                    'reason' => $result['reason'],
                ]);
            }

            $results[] = [
                'device_token_id' => $deviceToken->id,
                'ok' => $result['ok'],
                'status' => $result['status'],
                'reason' => $result['reason'],
                'pruned' => $pruned,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(string $title, string $body, array $data): array
    {
        return array_merge([
            'aps' => [
                'alert' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'sound' => 'default',
            ],
        ], $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function silentPayload(array $data): array
    {
        return array_merge([
            'aps' => [
                'content-available' => 1,
            ],
        ], $data);
    }
}
