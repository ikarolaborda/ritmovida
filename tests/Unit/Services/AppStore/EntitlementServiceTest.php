<?php

declare(strict_types=1);

namespace Tests\Unit\Services\AppStore;

use App\Enums\SubscriptionStatusEnum;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AppStore\AppStoreNotification;
use App\Services\AppStore\AppStoreTransaction;
use App\Services\AppStore\EntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EntitlementServiceTest extends TestCase
{
    use RefreshDatabase;

    private EntitlementService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new EntitlementService;
    }

    #[Test]
    public function it_marks_a_subscription_active_from_a_fresh_transaction(): void
    {
        $user = User::factory()->create();

        $subscription = $this->service->applyTransaction($user, $this->transaction([
            'expiresDate' => CarbonImmutable::now()->addMonth(),
        ]));

        $this->assertSame(SubscriptionStatusEnum::Active, $subscription->status);
        $this->assertTrue($this->service->hasActiveEntitlement($user));
    }

    #[Test]
    public function it_expires_a_subscription_when_the_period_has_already_ended(): void
    {
        $user = User::factory()->create();

        $subscription = $this->service->applyTransaction($user, $this->transaction([
            'expiresDate' => CarbonImmutable::now()->subDay(),
        ]));

        $this->assertSame(SubscriptionStatusEnum::Expired, $subscription->status);
        $this->assertFalse($this->service->hasActiveEntitlement($user));
    }

    #[Test]
    public function it_ignores_an_out_of_order_older_event(): void
    {
        $user = User::factory()->create();
        $original = '2000000000000777';

        $this->service->applyTransaction($user, $this->transaction([
            'originalTransactionId' => $original,
            'signedDate' => CarbonImmutable::now(),
            'expiresDate' => CarbonImmutable::now()->addMonth(),
        ]));

        // A stale EXPIRED event signed earlier must not downgrade the fresher Active state.
        $this->service->applyNotification(
            $this->notification('EXPIRED', CarbonImmutable::now()->subWeek()),
            $this->transaction([
                'originalTransactionId' => $original,
                'signedDate' => CarbonImmutable::now()->subWeek(),
                'expiresDate' => CarbonImmutable::now()->subWeek(),
            ]),
        );

        $this->assertSame(SubscriptionStatusEnum::Active, $user->appleSubscription()->first()->status);
    }

    #[Test]
    public function it_is_idempotent_for_a_replayed_transaction(): void
    {
        $user = User::factory()->create();
        $transaction = $this->transaction(['originalTransactionId' => '2000000000000888']);

        $this->service->applyTransaction($user, $transaction);
        $this->service->applyTransaction($user, $transaction);

        $this->assertSame(1, Subscription::query()->where('original_transaction_id', '2000000000000888')->count());
    }

    #[Test]
    public function it_transitions_from_active_through_grace_to_billing_retry(): void
    {
        $user = User::factory()->create();
        $original = '2000000000000999';

        $this->service->applyTransaction($user, $this->transaction([
            'originalTransactionId' => $original,
            'signedDate' => CarbonImmutable::now()->subDays(3),
        ]));

        $this->service->applyNotification(
            $this->notification('DID_FAIL_TO_RENEW', CarbonImmutable::now()->subDays(2), 'GRACE_PERIOD'),
            $this->transaction(['originalTransactionId' => $original, 'signedDate' => CarbonImmutable::now()->subDays(2)]),
        );
        $this->assertSame(SubscriptionStatusEnum::InGrace, $user->appleSubscription()->first()->status);
        $this->assertTrue($this->service->hasActiveEntitlement($user));

        $this->service->applyNotification(
            $this->notification('GRACE_PERIOD_EXPIRED', CarbonImmutable::now()->subDay()),
            $this->transaction(['originalTransactionId' => $original, 'signedDate' => CarbonImmutable::now()->subDay()]),
        );
        $this->assertSame(SubscriptionStatusEnum::BillingRetry, $user->appleSubscription()->first()->status);
        $this->assertFalse($this->service->hasActiveEntitlement($user));
    }

    #[Test]
    public function it_marks_refunded_from_a_refund_notification(): void
    {
        $user = User::factory()->create();
        $original = '2000000000001111';

        $this->service->applyTransaction($user, $this->transaction(['originalTransactionId' => $original]));

        $this->service->applyNotification(
            $this->notification('REFUND', CarbonImmutable::now()->addMinute()),
            $this->transaction([
                'originalTransactionId' => $original,
                'signedDate' => CarbonImmutable::now()->addMinute(),
                'revocationDate' => CarbonImmutable::now(),
                'revocationReason' => 1,
            ]),
        );

        $this->assertSame(SubscriptionStatusEnum::Refunded, $user->appleSubscription()->first()->status);
        $this->assertFalse($this->service->hasActiveEntitlement($user));
    }

    #[Test]
    public function it_maps_an_unmapped_notification_to_a_user_by_app_account_token(): void
    {
        $user = User::factory()->create();
        $token = (string) Str::uuid();
        $user->app_account_token = $token;
        $user->save();

        // No subscription row yet — the notification arrives before any client verify call.
        $subscription = $this->service->applyNotification(
            $this->notification('SUBSCRIBED', CarbonImmutable::now()),
            $this->transaction(['appAccountToken' => $token]),
        );

        $this->assertNotNull($subscription);
        $this->assertSame($user->id, $subscription->user_id);
    }

    #[Test]
    public function it_treats_an_active_subscription_whose_period_has_just_passed_as_unentitled(): void
    {
        $user = User::factory()->create();

        // Status says Active but the period end is in the past — entitlement must require a future end.
        Subscription::factory()->for($user)->create([
            'status' => SubscriptionStatusEnum::Active,
            'current_period_end' => CarbonImmutable::now()->subSecond(),
        ]);

        $this->assertFalse($this->service->hasActiveEntitlement($user));
    }

    #[Test]
    public function it_returns_null_for_a_notification_without_a_verified_transaction(): void
    {
        $this->assertNull($this->service->applyNotification(
            $this->notification('DID_RENEW', CarbonImmutable::now()),
            null,
        ));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function transaction(array $overrides = []): AppStoreTransaction
    {
        $now = CarbonImmutable::now();

        return AppStoreTransaction::fromPayload(array_merge([
            'transactionId' => '2000000000000001',
            'originalTransactionId' => '2000000000000001',
            'productId' => 'aerolambda.tech.heartbeatapp.pro.monthly',
            'environment' => 'Sandbox',
            'signedDate' => $now->getTimestampMs(),
            'purchaseDate' => $now->getTimestampMs(),
            'expiresDate' => $now->addMonth()->getTimestampMs(),
        ], $this->toMillis($overrides)));
    }

    private function notification(string $type, CarbonImmutable $signedDate, ?string $subtype = null): AppStoreNotification
    {
        return AppStoreNotification::fromPayload([
            'notificationUUID' => (string) Str::uuid(),
            'notificationType' => $type,
            'subtype' => $subtype,
            'signedDate' => $signedDate->getTimestampMs(),
            'data' => ['environment' => 'Sandbox'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function toMillis(array $overrides): array
    {
        foreach (['signedDate', 'purchaseDate', 'expiresDate', 'revocationDate'] as $key) {
            if (isset($overrides[$key]) && $overrides[$key] instanceof CarbonImmutable) {
                $overrides[$key] = $overrides[$key]->getTimestampMs();
            }
        }

        return $overrides;
    }
}
