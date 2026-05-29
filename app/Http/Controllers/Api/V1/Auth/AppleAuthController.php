<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ResolveAppleUser;
use App\Exceptions\AppleAuthException;
use App\Exceptions\AppleEmailCollisionException;
use App\Http\Controllers\Api\V1\Auth\Concerns\IssuesApiToken;
use App\Http\Requests\Api\V1\Auth\AppleAuthRequest;
use App\Services\Auth\AppleIdentityVerifier;
use Illuminate\Http\JsonResponse;

final class AppleAuthController
{
    use IssuesApiToken;

    public function __construct(
        private readonly AppleIdentityVerifier $verifier,
        private readonly ResolveAppleUser $resolveAppleUser,
    ) {}

    public function __invoke(AppleAuthRequest $request): JsonResponse
    {
        try {
            $identity = $this->verifier->verify(
                $request->validated(AppleAuthRequest::IDENTITY_TOKEN),
                $request->validated(AppleAuthRequest::NONCE),
                (string) config('services.apple.client_id'),
            );
        } catch (AppleAuthException) {
            return response()->json(['message' => __('auth.failed')], JsonResponse::HTTP_UNAUTHORIZED);
        }

        try {
            $user = $this->resolveAppleUser->execute(
                $identity,
                $request->validated(AppleAuthRequest::NAME),
            );
        } catch (AppleEmailCollisionException) {
            return response()->json(
                ['message' => 'An account with this email already exists. Sign in with your password, then link Apple.'],
                JsonResponse::HTTP_CONFLICT,
            );
        }

        return $this->issueTokenResponse(
            $user,
            $user->wasRecentlyCreated ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK,
        );
    }
}
