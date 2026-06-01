<?php

declare(strict_types=1);

namespace App\Console\Commands\Subscriptions;

use App\Exceptions\AppStoreVerificationException;
use App\Models\SubscriptionEvent;
use App\Services\AppStore\AppStoreJwsVerifier;
use App\Services\AppStore\AppStoreTransaction;
use App\Services\AppStore\EntitlementService;
use Illuminate\Console\Command;

/**
 * Reprocesses App Store notifications that could not be mapped to a user when first received
 * (webhook-first delivery, or a transaction whose row did not yet exist). Idempotent: events that
 * still cannot be mapped stay pending, and re-applying a mapped event is a no-op in the projector.
 */
class ReconcileSubscriptions extends Command
{
    /**
     * @var string
     */
    protected $signature = 'subscriptions:reconcile';

    /**
     * @var string
     */
    protected $description = 'Reprocess subscription notifications that were stored unmapped to a user.';

    public function handle(AppStoreJwsVerifier $verifier, EntitlementService $entitlements): int
    {
        $pending = SubscriptionEvent::query()->whereNull('processed_at')->get();
        $reconciled = 0;

        foreach ($pending as $event) {
            try {
                $notification = $verifier->verifyNotification($event->signed_payload);
            } catch (AppStoreVerificationException) {
                continue;
            }

            $transaction = $this->verifiedTransaction($verifier, $notification->signedTransactionInfo);
            $subscription = $entitlements->applyNotification($notification, $transaction);

            if ($subscription === null) {
                continue;
            }

            $event->original_transaction_id = $transaction?->originalTransactionId;
            $event->processed_at = now();
            $event->processing_error = null;
            $event->save();

            $reconciled++;
        }

        $this->info("Reconciled {$reconciled} of {$pending->count()} pending notification(s).");

        return self::SUCCESS;
    }

    private function verifiedTransaction(AppStoreJwsVerifier $verifier, ?string $signedTransactionInfo): ?AppStoreTransaction
    {
        if ($signedTransactionInfo === null) {
            return null;
        }

        try {
            return $verifier->verifyTransaction($signedTransactionInfo);
        } catch (AppStoreVerificationException) {
            return null;
        }
    }
}
