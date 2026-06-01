<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Apple;

use App\Exceptions\AppStoreVerificationException;
use App\Http\Requests\Api\V1\Subscriptions\AppStoreNotificationRequest;
use App\Models\SubscriptionEvent;
use App\Services\AppStore\AppStoreJwsVerifier;
use App\Services\AppStore\AppStoreTransaction;
use App\Services\AppStore\EntitlementService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

/**
 * App Store Server Notifications v2 endpoint. Public (Apple posts it, signature is the auth), but
 * every payload is signature-verified before anything is trusted. Idempotent on notification_uuid
 * (replay protection), durably logs every verified notification — even ones it can't yet map to a
 * user — and returns 200 quickly so Apple does not retry a successfully-received notification.
 */
final class AppStoreNotificationController
{
    public function __construct(
        private readonly AppStoreJwsVerifier $verifier,
        private readonly EntitlementService $entitlements,
    ) {}

    public function __invoke(AppStoreNotificationRequest $request): JsonResponse
    {
        $signedPayload = $request->validated(AppStoreNotificationRequest::SIGNED_PAYLOAD);

        try {
            $notification = $this->verifier->verifyNotification($signedPayload);
        } catch (AppStoreVerificationException) {
            return response()->json(['message' => 'Invalid signature.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Replay protection: a notification_uuid we have already stored is acknowledged, not re-applied.
        if (SubscriptionEvent::query()->where('notification_uuid', $notification->notificationUuid)->exists()) {
            return response()->json(['message' => 'Already processed.']);
        }

        $transaction = $this->verifiedTransaction($notification->signedTransactionInfo);
        $subscription = $this->entitlements->applyNotification($notification, $transaction);

        try {
            SubscriptionEvent::query()->create([
                'notification_uuid' => $notification->notificationUuid,
                'type' => $notification->notificationType,
                'subtype' => $notification->subtype,
                'original_transaction_id' => $transaction?->originalTransactionId,
                'signed_payload' => $signedPayload,
                'signed_at' => $notification->signedDate,
                'processed_at' => $subscription !== null ? now() : null,
                'processing_error' => $subscription === null ? $this->unprocessedReason($transaction) : null,
            ]);
        } catch (QueryException) {
            // A concurrent delivery of the same notification won the unique race — already handled.
            return response()->json(['message' => 'Already processed.']);
        }

        return response()->json(['message' => 'ok']);
    }

    private function verifiedTransaction(?string $signedTransactionInfo): ?AppStoreTransaction
    {
        if ($signedTransactionInfo === null) {
            return null;
        }

        try {
            return $this->verifier->verifyTransaction($signedTransactionInfo);
        } catch (AppStoreVerificationException) {
            return null;
        }
    }

    private function unprocessedReason(?AppStoreTransaction $transaction): string
    {
        return $transaction === null ? 'no_verified_transaction' : 'unmapped_user';
    }
}
