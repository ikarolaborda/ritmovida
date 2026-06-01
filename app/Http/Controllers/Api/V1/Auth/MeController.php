<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;

final class MeController
{
    public function __invoke(Request $request): UserResource
    {
        $user = $request->user();

        /*
         * Ensure the StoreKit2 correlation identifier exists so the iOS client can send it as
         * Product.PurchaseOption.appAccountToken at purchase. /me is the client's bootstrap call,
         * so minting it here (once, lazily) keeps the write out of UserResource serialization.
         */
        $user->appAccountToken();

        return UserResource::make($user->load('profile'));
    }
}
