<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth\Concerns;

use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

trait IssuesApiToken
{
    /**
     * Mobile clients currently receive a full-access token; tighten abilities
     * here once per-endpoint scopes are introduced.
     *
     * @var list<string>
     */
    protected array $tokenAbilities = ['*'];

    protected function issueTokenResponse(User $user, int $status): JsonResponse
    {
        $token = $user->createToken('mobile', $this->tokenAbilities);

        return UserResource::make($user->load('profile'))
            ->additional([
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'abilities' => $this->tokenAbilities,
            ])
            ->response()
            ->setStatusCode($status);
    }
}
