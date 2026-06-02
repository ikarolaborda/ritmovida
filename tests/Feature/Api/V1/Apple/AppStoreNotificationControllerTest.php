<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Apple;

use App\Enums\SubscriptionStatusEnum;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AppStore\BuildsAppStorePayloads;
use Tests\TestCase;

final class AppStoreNotificationControllerTest extends TestCase
{
    use BuildsAppStorePayloads;
    use RefreshDatabase;

    #[Test]
    public function it_processes_a_did_renew_notification_and_updates_entitlement(): void
    {
        $this->fakeAppStoreVerifier();
        $user = User::factory()->create();
        Subscription::factory()->for($user)->expired()->create([
            'original_transaction_id' => '2000000000003001',
            'last_signed_at' => now()->subMonth(),
        ]);

        $transaction = $this->signedTransaction([
            'originalTransactionId' => '2000000000003001',
            'expiresDate' => now()->addMonth()->getTimestampMs(),
        ]);

        $this->postJson('/api/v1/apple/asn', [
            'signedPayload' => $this->signedNotification('DID_RENEW', $transaction),
        ])->assertOk();

        $this->assertSame(SubscriptionStatusEnum::Active, $user->appleSubscription()->first()->status);
        $this->assertDatabaseCount('subscription_events', 1);
    }

    #[Test]
    public function it_is_idempotent_on_a_replayed_notification_uuid(): void
    {
        $this->fakeAppStoreVerifier();
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create(['original_transaction_id' => '2000000000003002']);

        $payload = $this->signedNotification(
            'DID_RENEW',
            $this->signedTransaction(['originalTransactionId' => '2000000000003002']),
            ['notificationUUID' => 'fixed-uuid-3002'],
        );

        $this->postJson('/api/v1/apple/asn', ['signedPayload' => $payload])->assertOk();
        $this->postJson('/api/v1/apple/asn', ['signedPayload' => $payload])->assertOk();

        $this->assertDatabaseCount('subscription_events', 1);
    }

    #[Test]
    public function it_rejects_an_invalid_signature(): void
    {
        $fake = $this->fakeAppStoreVerifier();
        $fake->rejectAll = true;

        $this->postJson('/api/v1/apple/asn', ['signedPayload' => 'garbage'])
            ->assertStatus(400);

        $this->assertDatabaseCount('subscription_events', 0);
    }

    #[Test]
    public function it_stores_an_unmapped_notification_for_reconciliation(): void
    {
        $this->fakeAppStoreVerifier();

        // No subscription row and no matching app_account_token -> cannot map to a user yet.
        $this->postJson('/api/v1/apple/asn', [
            'signedPayload' => $this->signedNotification(
                'DID_RENEW',
                $this->signedTransaction(['originalTransactionId' => '2000000000003003']),
            ),
        ])->assertOk();

        $this->assertDatabaseHas('subscription_events', [
            'original_transaction_id' => '2000000000003003',
            'processed_at' => null,
            'processing_error' => 'unmapped_user',
        ]);
    }
}
