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
     */
    public function notify(User $user, string $title, string $body, array $data = []): void
    {
        if (! $this->apns->isActive()) {
            return;
        }

        $payload = $this->payload($title, $body, $data);

        foreach ($user->deviceTokens()->get() as $deviceToken) {
            $result = $this->apns->send($deviceToken->token, $payload);

            if ($result['disabled']) {
                return;
            }

            if ($result['prune']) {
                $deviceToken->delete();
                Log::info('push.token_pruned', [
                    'user_id' => $user->id,
                    'device_token_id' => $deviceToken->id,
                    'reason' => $result['reason'],
                ]);

                continue;
            }

            if ($result['ok']) {
                $deviceToken->forceFill(['last_used_at' => now()])->save();

                continue;
            }

            Log::warning('push.send_failed', [
                'user_id' => $user->id,
                'device_token_id' => $deviceToken->id,
                'status' => $result['status'],
                'reason' => $result['reason'],
            ]);
        }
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
}
