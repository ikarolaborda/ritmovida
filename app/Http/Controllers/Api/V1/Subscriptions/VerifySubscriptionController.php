<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscriptions;

use App\Exceptions\AppStoreVerificationException;
use App\Http\Controllers\Api\V1\Subscriptions\Concerns\PresentsEntitlement;
use App\Http\Requests\Api\V1\Subscriptions\VerifySubscriptionRequest;
use App\Models\Subscription;
use App\Services\AppStore\AppStoreJwsVerifier;
use App\Services\AppStore\EntitlementService;
use App\Services\Entitlements\EntitlementService as EntitlementSpine;
use Illuminate\Http\JsonResponse;

final class VerifySubscriptionController
{
    use PresentsEntitlement;

    public function __construct(
        private readonly AppStoreJwsVerifier $verifier,
        private readonly EntitlementService $entitlements,
        private readonly EntitlementSpine $entitlementSpine,
    ) {}

    public function __invoke(VerifySubscriptionRequest $request): JsonResponse
    {
        try {
            $transaction = $this->verifier->verifyTransaction(
                $request->validated(VerifySubscriptionRequest::SIGNED_TRANSACTION),
            );
        } catch (AppStoreVerificationException) {
            return response()->json(['message' => 'Invalid signed transaction.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $request->user();

        // A genuine Apple transaction belongs to exactly one purchaser. If it is already owned by
        // another account, refuse rather than silently reassigning it (entitlement theft guard).
        $existing = Subscription::query()
            ->where('original_transaction_id', $transaction->originalTransactionId)
            ->first();

        if ($existing !== null && $existing->user_id !== $user->id) {
            return response()->json(['message' => 'This transaction belongs to another account.'], JsonResponse::HTTP_CONFLICT);
        }

        $subscription = $this->entitlements->applyTransaction($user, $transaction);

        return response()->json([
            'data' => $this->presentEntitlement($this->entitlementSpine, $user, $subscription),
        ]);
    }
}
