<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LogoutController
{
    public function __invoke(Request $request): JsonResponse
    {
        // Device-local logout: revoke only the token used for this request, not every device.
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => __('Logged out.')]);
    }
}
