<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Starts the web Sign in with Apple flow. `response_type=code id_token` + `response_mode=form_post`
 * makes Apple POST the identity token straight to our callback, so no code exchange (and no
 * client-secret JWT) is needed.
 *
 * State is STATELESS: the raw nonce + an issued-at timestamp are sealed into the OAuth `state`
 * with Laravel's encrypter (AES-GCM keyed on APP_KEY). Apple echoes `state` back unchanged, the
 * callback decrypts it, and an attacker cannot forge one — so `state` is both the CSRF control and
 * the nonce carrier with no server-side session. This is what lets the cross-site form_post work
 * regardless of the session cookie's SameSite policy.
 */
final class AppleRedirectController
{
    private const string AUTHORIZE_URL = 'https://appleid.apple.com/auth/authorize';

    public function __invoke(): RedirectResponse
    {
        $clientId = (string) config('services.apple.web_client_id');
        $redirectUrl = (string) config('services.apple.redirect_url');

        abort_if($clientId === '' || $redirectUrl === '', 404);

        $rawNonce = Str::random(64);

        $state = Crypt::encryptString((string) json_encode([
            'v' => 1,
            'n' => $rawNonce,
            't' => now()->timestamp,
        ]));

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUrl,
            'response_type' => 'code id_token',
            'response_mode' => 'form_post',
            'scope' => 'name email',
            'state' => $state,
            // Apple echoes this in the id_token's `nonce` claim; the verifier compares it against
            // SHA-256 of the raw nonce sealed in `state`.
            'nonce' => hash('sha256', $rawNonce),
        ]);

        return redirect()->away(self::AUTHORIZE_URL.'?'.$query);
    }
}
