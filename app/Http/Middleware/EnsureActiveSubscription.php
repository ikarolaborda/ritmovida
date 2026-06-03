<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Gates the paid AI routes on an active entitlement — but fails OPEN by design. It denies only when
 * enforcement is explicitly on, products are configured, the user is not grandfathered, and the
 * provider-agnostic spine reports no entitlement at all. Any other condition (flag off, no products
 * yet, infra error) lets the request through so a rollout can never lock out users.
 *
 * The spine OR-combines every provider (comp, Apple, Paddle), so a subscription bought on ANY
 * surface entitles the same user everywhere: a web Paddle subscriber clears this gate on the mobile
 * API, and an Apple mobile subscriber clears it on the web — they are one user on one backend.
 */
final class EnsureActiveSubscription
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('heartbeat.subscriptions.enforce')) {
            return $next($request);
        }

        // No products configured means the paywall isn't live yet — never deny.
        if (config('heartbeat.subscriptions.products') === []) {
            return $next($request);
        }

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($this->isGrandfathered($user)) {
            return $next($request);
        }

        try {
            if ($this->entitlements->hasActiveEntitlement($user)) {
                return $next($request);
            }
        } catch (Throwable $exception) {
            // Never deny access because the entitlement lookup itself failed.
            report($exception);

            return $next($request);
        }

        return response()->json([
            'error' => 'subscription_required',
            'entitlement' => config('heartbeat.subscriptions.entitlement'),
            'products' => config('heartbeat.subscriptions.products'),
        ], Response::HTTP_PAYMENT_REQUIRED);
    }

    private function isGrandfathered(User $user): bool
    {
        $cutoff = config('heartbeat.subscriptions.grandfather_before');

        if (! is_string($cutoff) || $cutoff === '') {
            return false;
        }

        try {
            return $user->created_at !== null
                && $user->created_at->lessThanOrEqualTo(CarbonImmutable::parse($cutoff));
        } catch (Throwable) {
            return false;
        }
    }
}
