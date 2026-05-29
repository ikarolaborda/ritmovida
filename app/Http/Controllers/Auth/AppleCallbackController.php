<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResolveAppleUser;
use App\Exceptions\AppleAuthException;
use App\Exceptions\AppleEmailCollisionException;
use App\Services\Auth\AppleIdentityVerifier;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;

/**
 * Receives Apple's form_post, verifies the identity token, and logs the user into the web session.
 *
 * Security posture: the route is CSRF-exempt (cross-site POST from Apple), so the encrypted,
 * unforgeable `state` is the CSRF control; the raw nonce is recovered from `state` (not the
 * session); the id_token audience is pinned to the web Services ID so an iOS-bundle token cannot
 * be replayed here; only verified token claims are trusted; the session is regenerated on login;
 * and the post-login redirect is a fixed internal route. The callback is side-effect-free beyond
 * account resolution + login, so replaying a captured callback within the TTL only re-logs in the
 * same user (accepted residual risk of the stateless design).
 */
final class AppleCallbackController
{
    private const int STATE_TTL_SECONDS = 600;

    private const int CLOCK_SKEW_SECONDS = 60;

    public function __construct(
        private readonly AppleIdentityVerifier $verifier,
        private readonly ResolveAppleUser $resolveAppleUser,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $rawNonce = $this->rawNonceFromState((string) $request->input('state', ''));

        if ($rawNonce === null) {
            return $this->failed();
        }

        $identityToken = (string) $request->input('id_token', '');

        if ($identityToken === '') {
            return $this->failed();
        }

        try {
            $identity = $this->verifier->verify(
                $identityToken,
                $rawNonce,
                (string) config('services.apple.web_client_id'),
            );
        } catch (AppleAuthException) {
            return $this->failed();
        }

        try {
            $user = $this->resolveAppleUser->execute($identity);
        } catch (AppleEmailCollisionException) {
            return redirect()->route('login')->withErrors([
                'email' => __('An account with this email already exists. Sign in with your password, then link Apple.'),
            ]);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    /**
     * Recovers the raw nonce from the encrypted `state`, failing closed on a missing, tampered,
     * malformed, or expired value.
     */
    private function rawNonceFromState(string $state): ?string
    {
        if ($state === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($state), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        $nonce = $decoded['n'] ?? null;
        $issuedAt = $decoded['t'] ?? null;

        if (! is_string($nonce) || $nonce === '' || ! is_int($issuedAt)) {
            return null;
        }

        $age = now()->timestamp - $issuedAt;

        if ($age < -self::CLOCK_SKEW_SECONDS || $age > self::STATE_TTL_SECONDS) {
            return null;
        }

        return $nonce;
    }

    private function failed(): RedirectResponse
    {
        return redirect()->route('login')->withErrors([
            'email' => __('We could not sign you in with Apple. Please try again.'),
        ]);
    }
}
