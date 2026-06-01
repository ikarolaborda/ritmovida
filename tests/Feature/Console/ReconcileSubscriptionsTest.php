<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\SubscriptionEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AppStore\BuildsAppStorePayloads;
use Tests\TestCase;

final class ReconcileSubscriptionsTest extends TestCase
{
    use BuildsAppStorePayloads;
    use RefreshDatabase;

    #[Test]
    public function it_reconciles_a_previously_unmapped_event_once_the_user_can_be_resolved(): void
    {
        $this->fakeAppStoreVerifier();

        $token = (string) Str::uuid();
        $payload = $this->signedNotification(
            'SUBSCRIBED',
            $this->signedTransaction([
                'originalTransactionId' => '2000000000004001',
                'appAccountToken' => $token,
            ]),
        );

        // Stored unmapped (the user did not exist / had no token when Apple first delivered it).
        SubscriptionEvent::factory()->create([
            'original_transaction_id' => '2000000000004001',
            'signed_payload' => $payload,
            'processed_at' => null,
            'processing_error' => 'unmapped_user',
        ]);

        $user = User::factory()->create();
        $user->app_account_token = $token;
        $user->save();

        $this->artisan('subscriptions:reconcile')->assertSuccessful();

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'original_transaction_id' => '2000000000004001',
        ]);
        $this->assertNotNull(SubscriptionEvent::query()->first()->processed_at);
    }
}
