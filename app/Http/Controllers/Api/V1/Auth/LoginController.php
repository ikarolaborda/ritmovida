<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\IssuesApiToken;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class LoginController
{
    use IssuesApiToken;

    public function __invoke(LoginRequest $request): JsonResponse
    {
        $user = User::query()
            ->where('email', $request->validated(LoginRequest::EMAIL))
            ->first();

        // A single generic message for both unknown email and bad password avoids account enumeration.
        if ($user === null || ! Hash::check($request->validated(LoginRequest::PASSWORD), $user->password)) {
            throw ValidationException::withMessages([
                LoginRequest::EMAIL => [__('auth.failed')],
            ]);
        }

        return $this->issueTokenResponse($user, JsonResponse::HTTP_OK);
    }
}
