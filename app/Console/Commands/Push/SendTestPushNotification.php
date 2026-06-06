<?php

declare(strict_types=1);

namespace App\Console\Commands\Push;

use App\Models\User;
use App\Services\Push\PushNotifier;
use Illuminate\Console\Command;

class SendTestPushNotification extends Command
{
    /**
     * @var string
     */
    protected $signature = 'push:test
                            {user : Email or ID of the user to notify}
                            {--title=Ritmovida : Notification title}
                            {--body=Push notifications are working. : Notification body}';

    /**
     * @var string
     */
    protected $description = 'Send a test push to every device a user has registered, reporting per-device APNs status.';

    public function handle(PushNotifier $notifier): int
    {
        $identifier = (string) $this->argument('user');

        $user = ctype_digit($identifier)
            ? User::query()->find((int) $identifier)
            : User::query()->where('email', $identifier)->first();

        if ($user === null) {
            $this->error("No user found matching [{$identifier}].");

            return self::FAILURE;
        }

        /** @var array{enabled: bool, environment: string, bundle_id: ?string} $config */
        $config = config('heartbeat.push.apns');

        if ($config['enabled'] !== true) {
            $this->error('Push is disabled — set APNS_ENABLED=true and configure the APNs key.');

            return self::FAILURE;
        }

        $this->line("APNs environment: <info>{$config['environment']}</info> · topic <info>{$config['bundle_id']}</info>");
        $this->line('(dev/Xcode builds use sandbox; TestFlight/App Store use production — they must match this.)');

        if ($user->deviceTokens()->count() === 0) {
            $this->warn("User [{$user->email}] has no registered device tokens. Open the app and sign in on a device first.");

            return self::FAILURE;
        }

        $results = $notifier->notify($user, (string) $this->option('title'), (string) $this->option('body'));

        $this->table(
            ['Device token', 'OK', 'HTTP', 'Reason', 'Pruned'],
            array_map(static fn (array $row): array => [
                $row['device_token_id'],
                $row['ok'] ? 'yes' : 'no',
                $row['status'],
                $row['reason'] ?? '—',
                $row['pruned'] ? 'yes' : 'no',
            ], $results),
        );

        $delivered = count(array_filter($results, static fn (array $row): bool => $row['ok']));
        $this->info("Delivered to {$delivered} of ".count($results).' device(s).');

        return self::SUCCESS;
    }
}
