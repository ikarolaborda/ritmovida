<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Exceptions\AppleEmailCollisionException;
use App\Models\User;
use App\Services\Auth\AppleIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Resolves a verified Apple identity to a local user, shared by the API (token) and web (session)
 * sign-in paths so the account-linking policy lives in exactly one place.
 *
 * `sub` is the only hard identity key. An email is allowed to LINK an Apple identity onto an
 * existing account (auth idempotency) only when Apple asserts it is verified AND not a private
 * relay — a relay/unverified address remains the recycled-email takeover vector and is rejected.
 * A returned user's `wasRecentlyCreated` distinguishes a fresh sign-up from a returning login.
 */
final class ResolveAppleUser
{
    /**
     * @throws AppleEmailCollisionException when the email belongs to an account that cannot be
     *                                      safely linked (relay/unverified, or already linked to a
     *                                      different Apple id)
     */
    public function execute(AppleIdentity $identity, ?string $name = null): User
    {
        return DB::transaction(function () use ($identity, $name): User {
            $existing = User::query()
                ->where('apple_user_id', $identity->sub)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $this->absorbRealEmail($existing, $identity);

                return $existing;
            }

            if ($identity->email !== null) {
                $byEmail = User::query()
                    ->where('email', $identity->email)
                    ->lockForUpdate()
                    ->first();

                if ($byEmail !== null) {
                    return $this->linkToExisting($byEmail, $identity);
                }
            }

            return $this->createUser($identity, $name);
        });
    }

    /**
     * A returning Apple user whose stored email is still the synthetic fallback gets their real,
     * Apple-verified address absorbed — but never one already owned by another account.
     */
    private function absorbRealEmail(User $user, AppleIdentity $identity): void
    {
        if (! $user->hasSyntheticAppleEmail() || ! $identity->hasLinkableEmail()) {
            return;
        }

        $taken = User::query()
            ->where('email', $identity->email)
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($taken) {
            return;
        }

        $user->email = (string) $identity->email;
        $user->email_verified_at = now();
        $user->save();
    }

    private function linkToExisting(User $byEmail, AppleIdentity $identity): User
    {
        // Never re-point an account that is already tied to a different Apple identity.
        if ($byEmail->apple_user_id !== null && $byEmail->apple_user_id !== $identity->sub) {
            throw new AppleEmailCollisionException;
        }

        // Only a verified, non-relay email earns a silent link; relay/unverified collisions keep
        // the takeover guard and must re-authenticate with their password first.
        if (! $identity->hasLinkableEmail()) {
            throw new AppleEmailCollisionException;
        }

        $byEmail->apple_user_id = $identity->sub;
        $byEmail->email_verified_at ??= now();
        $byEmail->save();

        return $byEmail;
    }

    private function createUser(AppleIdentity $identity, ?string $name): User
    {
        $user = new User;
        $user->name = $name ?? 'Heartbeat user';
        // Apple omits email after the first login and may hand back a private-relay address; the
        // synthetic fallback only satisfies the not-null+unique column — it is not a contact address.
        $user->email = $identity->email ?? $identity->sub.User::SYNTHETIC_APPLE_EMAIL_SUFFIX;

        if ($identity->hasLinkableEmail()) {
            $user->email_verified_at = now();
        }

        // Bootstrap (non-chosen) random password — password_set_at stays null until the user sets one.
        $user->password = Hash::make(Str::random(40));
        $user->apple_user_id = $identity->sub;
        $user->save();

        return $user;
    }
}
