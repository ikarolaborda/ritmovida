<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscriptions;

use App\Http\Controllers\Api\V1\Subscriptions\Concerns\PresentsEntitlement;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SubscriptionStatusController
{
    use PresentsEntitlement;

    public function __construct(private readonly EntitlementService $entitlements) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->presentEntitlement($this->entitlements, $user, $user->appleSubscription()->first()),
        ]);
    }
}
