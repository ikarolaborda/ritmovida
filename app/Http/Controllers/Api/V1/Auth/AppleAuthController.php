<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\AppleAuthException;
use App\Http\Controllers\Api\V1\Auth\Concerns\IssuesApiToken;
use App\Http\Requests\Api\V1\Auth\AppleAuthRequest;
use App\Models\User;
use App\Services\Auth\AppleIdentityVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class AppleAuthController
{
    use IssuesApiToken;

    public function __construct(private readonly AppleIdentityVerifier $verifier) {}

    public function __invoke(AppleAuthRequest $request): JsonResponse
    {
        try {
            $identity = $this->verifier->verify(
                $request->validated(AppleAuthRequest::IDENTITY_TOKEN),
                $request->validated(AppleAuthRequest::NONCE),
            );
        } catch (AppleAuthException) {
            return response()->json(['message' => __('auth.failed')], JsonResponse::HTTP_UNAUTHORIZED);
        }

        $existing = User::query()
            ->where('apple_user_id', $identity->sub)
            ->first();

        if ($existing !== null) {
            return $this->issueTokenResponse($existing, JsonResponse::HTTP_OK);
        }

        // Never silently link a new Apple identity onto an account that already owns this email —
        // recycled/relay addresses make that an account-takeover vector. The owner must sign in
        // with their existing credentials first, then link Apple from inside the session.
        if ($identity->email !== null && User::query()->where('email', $identity->email)->exists()) {
            return response()->json(
                ['message' => 'An account with this email already exists. Sign in with your password, then link Apple.'],
                JsonResponse::HTTP_CONFLICT,
            );
        }

        $user = new User;
        $user->name = $request->validated(AppleAuthRequest::NAME) ?? 'Heartbeat user';
        // Apple omits email after the first login and may hand back a private-relay address; the
        // synthetic fallback only satisfies the not-null+unique column — it is not a contact address.
        $user->email = $identity->email ?? $identity->sub.'@appleid.local';
        $user->password = Hash::make(Str::random(40));
        $user->apple_user_id = $identity->sub;
        $user->save();

        return $this->issueTokenResponse($user, JsonResponse::HTTP_CREATED);
    }
}
