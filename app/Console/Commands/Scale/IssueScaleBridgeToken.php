<?php

declare(strict_types=1);

namespace App\Console\Commands\Scale;

use App\Models\User;
use Illuminate\Console\Command;

class IssueScaleBridgeToken extends Command
{
    /**
     * @var string
     */
    protected $signature = 'scale:issue-token
                            {user : Email or ID of the user the token belongs to}
                            {--name= : Override the token name (defaults to config heartbeat.scale.bridge_token_name)}';

    /**
     * @var string
     */
    protected $description = 'Issue a Sanctum API token for the Python scale-bridge sidecar.';

    public function handle(): int
    {
        $identifier = (string) $this->argument('user');

        $user = ctype_digit($identifier)
            ? User::query()->find((int) $identifier)
            : User::query()->where('email', $identifier)->first();

        if ($user === null) {
            $this->error("No user found matching [{$identifier}].");

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?? config('heartbeat.scale.bridge_token_name', 'scale-bridge'));

        $token = $user->createToken(
            name: $name,
            abilities: ['scale-readings:write'],
        );

        $this->info("Issued token for user [{$user->email}]:");
        $this->line('');
        $this->line('  '.$token->plainTextToken);
        $this->line('');
        $this->warn('Store this immediately — Sanctum will not show it again.');
        $this->line('Use it as `SCALE_BRIDGE_TOKEN` for tools/scale-bridge.');

        return self::SUCCESS;
    }
}
