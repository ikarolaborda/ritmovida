<?php

declare(strict_types=1);

namespace App\Services\AppStore;

use App\Enums\SubscriptionStatusEnum;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Projects Apple-signed transactions and notifications onto a user's subscription entitlement.
 *
 * Transaction facts (expiresDate, revocationDate) are the primary source of truth; a notification's
 * type/subtype only refines the lifecycle status (grace vs retry, refund vs revoke). Application is
 * idempotent and out-of-order safe: a replayed or stale event whose signed date is not newer than
 * the last applied one is a no-op, so events may arrive in any order or more than once.
 */
final class EntitlementService
{
    /**
     * Apply a verified transaction (e.g. from the client `verify` endpoint) to the user's
     * subscription. `$statusOverride` lets the notification path force a lifecycle status the bare
     * transaction can't express (in-grace, billing-retry, refunded).
     */
    public function applyTransaction(
        User $user,
        AppStoreTransaction $transaction,
        ?SubscriptionStatusEnum $statusOverride = null,
        ?CarbonImmutable $eventSignedAt = null,
    ): Subscription {
        $signedAt = $eventSignedAt ?? $transaction->signedDate;

        return DB::transaction(function () use ($user, $transaction, $statusOverride, $signedAt): Subscription {
            /** @var Subscription|null $existing */
            $existing = Subscription::query()
                ->where('original_transaction_id', $transaction->originalTransactionId)
                ->lockForUpdate()
                ->first();

            // Out-of-order guard: ignore an event no newer than the last one we applied.
            if ($existing !== null
                && $existing->last_signed_at !== null
                && $signedAt->lessThan($existing->last_signed_at)
            ) {
                return $existing;
            }

            $subscription = $existing ?? new Subscription;
            $status = $statusOverride ?? $this->statusFromTransaction($transaction);

            $subscription->user_id = $user->id;
            $subscription->original_transaction_id = $transaction->originalTransactionId;
            $subscription->product_id = $transaction->productId;
            $subscription->status = $status;
            $subscription->environment = $transaction->environment;
            $subscription->current_period_end = $transaction->expiresDate;
            $subscription->revoked_at = $transaction->revocationDate;
            $subscription->last_transaction_id = $transaction->transactionId;
            $subscription->last_signed_at = $signedAt;
            $subscription->raw_payload = $transaction->raw;

            if ($transaction->appAccountToken !== null) {
                $subscription->app_account_token = $transaction->appAccountToken;
            }

            $subscription->save();

            return $subscription;
        });
    }

    /**
     * Apply a verified notification. The embedded transaction (already verified by the caller) is
     * required to resolve the user and project the facts; without it the notification is metadata
     * only and the caller should store it for later reconciliation.
     */
    public function applyNotification(AppStoreNotification $notification, ?AppStoreTransaction $transaction): ?Subscription
    {
        if ($transaction === null) {
            return null;
        }

        $user = $this->resolveUser($transaction);

        if ($user === null) {
            return null;
        }

        return $this->applyTransaction(
            $user,
            $transaction,
            $this->statusOverrideFromNotification($notification),
            $notification->signedDate,
        );
    }

    public function hasActiveEntitlement(User $user): bool
    {
        $subscription = $user->appleSubscription()->first();

        if ($subscription === null) {
            return false;
        }

        if ($subscription->status === SubscriptionStatusEnum::InGrace) {
            return true;
        }

        if ($subscription->status === SubscriptionStatusEnum::Active) {
            return $subscription->current_period_end === null
                || $subscription->current_period_end->isFuture();
        }

        return false;
    }

    private function statusFromTransaction(AppStoreTransaction $transaction): SubscriptionStatusEnum
    {
        if ($transaction->isRevoked()) {
            return SubscriptionStatusEnum::Revoked;
        }

        if ($transaction->expiresDate !== null && $transaction->expiresDate->isPast()) {
            return SubscriptionStatusEnum::Expired;
        }

        return SubscriptionStatusEnum::Active;
    }

    private function statusOverrideFromNotification(AppStoreNotification $notification): ?SubscriptionStatusEnum
    {
        return match ($notification->notificationType) {
            'SUBSCRIBED', 'DID_RENEW' => SubscriptionStatusEnum::Active,
            'DID_FAIL_TO_RENEW' => $notification->subtype === 'GRACE_PERIOD'
                ? SubscriptionStatusEnum::InGrace
                : SubscriptionStatusEnum::BillingRetry,
            'GRACE_PERIOD_EXPIRED' => SubscriptionStatusEnum::BillingRetry,
            'EXPIRED' => SubscriptionStatusEnum::Expired,
            'REVOKE' => SubscriptionStatusEnum::Revoked,
            'REFUND' => SubscriptionStatusEnum::Refunded,
            default => null,
        };
    }

    private function resolveUser(AppStoreTransaction $transaction): ?User
    {
        $subscription = Subscription::query()
            ->where('original_transaction_id', $transaction->originalTransactionId)
            ->first();

        if ($subscription !== null) {
            return $subscription->user;
        }

        if ($transaction->appAccountToken !== null) {
            return User::query()
                ->where('app_account_token', $transaction->appAccountToken)
                ->first();
        }

        return null;
    }
}
