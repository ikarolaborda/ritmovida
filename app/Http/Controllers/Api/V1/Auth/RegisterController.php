<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\IssuesApiToken;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

final class RegisterController
{
    use IssuesApiToken;

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $user = new User;
        $user->name = $request->validated(RegisterRequest::NAME);
        $user->email = $request->validated(RegisterRequest::EMAIL);
        $user->password = Hash::make($request->validated(RegisterRequest::PASSWORD));
        $user->save();

        return $this->issueTokenResponse($user, JsonResponse::HTTP_CREATED);
    }
}
