<?php

declare(strict_types=1);

namespace App\Console\Commands\Subscriptions;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Grants or revokes a complimentary ("comp") paid entitlement on a single user by setting/clearing
 * users.subscription_comped_at. A comp outranks every billed source. Every change is audit-logged
 * with the previous and new value; revoking is supported so a grant is never irreversible.
 */
class CompSubscription extends Command
{
    protected $signature = 'subscriptions:comp
        {--email= : Resolve the user by email (mutually exclusive with --user-id)}
        {--user-id= : Resolve the user by id (mutually exclusive with --email)}
        {--revoke : Clear the comp instead of granting it}
        {--force : Skip the interactive confirmation}';

    protected $description = 'Grant or revoke a complimentary paid entitlement for a user (audit-logged).';

    public function handle(): int
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return self::FAILURE;
        }

        $revoking = (bool) $this->option('revoke');
        $previous = $user->subscription_comped_at;

        if ($revoking && $previous === null) {
            $this->info(sprintf('User #%d (%s) has no comp to revoke.', $user->id, $user->email));

            return self::SUCCESS;
        }

        if (! $revoking && $previous !== null) {
            $this->info(sprintf('User #%d (%s) is already comped (since %s).', $user->id, $user->email, $previous->toIso8601String()));

            return self::SUCCESS;
        }

        $action = $revoking ? 'revoke the comp for' : 'grant a comp to';

        if (! $this->option('force')
            && ! $this->confirm(sprintf('%s %s <%s>?', ucfirst($action), $user->name, $user->email))) {
            $this->info('Aborted. No change made.');

            return self::SUCCESS;
        }

        $user->subscription_comped_at = $revoking ? null : now();
        $user->save();

        Log::info('subscription comp changed', [
            'user_id' => $user->id,
            'email' => $user->email,
            'action' => $revoking ? 'revoke' : 'grant',
            'previous_comped_at' => $previous?->toIso8601String(),
            'new_comped_at' => $user->subscription_comped_at?->toIso8601String(),
            'actor' => 'console',
        ]);

        $this->info($revoking
            ? sprintf('Revoked the comp for user #%d (%s).', $user->id, $user->email)
            : sprintf('Granted a comp to user #%d (%s).', $user->id, $user->email));

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $email = $this->option('email');
        $userId = $this->option('user-id');

        if (($email === null) === ($userId === null)) {
            $this->error('Provide exactly one of --email or --user-id.');

            return null;
        }

        $user = $email !== null
            ? User::query()->where('email', (string) $email)->first()
            : User::query()->find((int) $userId);

        if ($user === null) {
            $this->error('No user found for the given identifier.');
        }

        return $user;
    }
}
