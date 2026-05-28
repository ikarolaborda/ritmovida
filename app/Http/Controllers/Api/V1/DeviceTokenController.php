<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreDeviceTokenRequest;
use App\Models\DeviceToken;
use Illuminate\Http\Response;

final class DeviceTokenController
{
    public function store(StoreDeviceTokenRequest $request): Response
    {
        // APNs device tokens are case-insensitive hex; normalize so the unique
        // index treats the same device consistently. A token is globally unique,
        // so re-registering reassigns it to the current user — a shared device
        // pushes to whoever is signed in now (one active user per device).
        $token = strtolower(trim($request->validated(StoreDeviceTokenRequest::TOKEN)));

        DeviceToken::query()->updateOrCreate(
            ['token' => $token],
            [
                'user_id' => $request->user()->id,
                'platform' => $request->validated(StoreDeviceTokenRequest::PLATFORM) ?? 'ios',
                'environment' => $request->validated(StoreDeviceTokenRequest::ENVIRONMENT),
                'last_used_at' => now(),
            ],
        );

        return response()->noContent();
    }
}
