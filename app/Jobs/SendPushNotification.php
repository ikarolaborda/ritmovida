<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\Push\PushNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Async boundary for push delivery so callers (e.g. the weekly report) stay
 * fully isolated from APNs latency or failure.
 */
final class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly bool $silent = false,
    ) {}

    public function handle(PushNotifier $notifier): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        if ($this->silent) {
            $notifier->notifySilent($user, $this->data);

            return;
        }

        $notifier->notify($user, $this->title, $this->body, $this->data);
    }
}
