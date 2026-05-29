<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Exceptions\AppleEmailCollisionException;
use App\Models\User;
use App\Services\Auth\AppleIdentity;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Resolves a verified Apple identity to a local user, shared by the API (token) and web (session)
 * sign-in paths so the account-linking policy lives in exactly one place.
 *
 * `sub` is the only identity key. A returned user's `wasRecentlyCreated` distinguishes a fresh
 * sign-up from a returning login.
 */
final class ResolveAppleUser
{
    /**
     * @throws AppleEmailCollisionException when the identity's email already belongs to another account
     */
    public function execute(AppleIdentity $identity, ?string $name = null): User
    {
        $existing = User::query()
            ->where('apple_user_id', $identity->sub)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        if ($identity->email !== null && User::query()->where('email', $identity->email)->exists()) {
            throw new AppleEmailCollisionException;
        }

        $user = new User;
        $user->name = $name ?? 'Heartbeat user';
        // Apple omits email after the first login and may hand back a private-relay address; the
        // synthetic fallback only satisfies the not-null+unique column — it is not a contact address.
        $user->email = $identity->email ?? $identity->sub.'@appleid.local';
        $user->password = Hash::make(Str::random(40));
        $user->apple_user_id = $identity->sub;
        $user->save();

        return $user;
    }
}
