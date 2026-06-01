<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Subscriptions;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AppStore\BuildsAppStorePayloads;
use Tests\TestCase;

final class VerifySubscriptionControllerTest extends TestCase
{
    use BuildsAppStorePayloads;
    use RefreshDatabase;

    #[Test]
    public function it_verifies_a_transaction_and_returns_entitlement(): void
    {
        $this->fakeAppStoreVerifier();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/subscriptions/verify', [
            'signed_transaction' => $this->signedTransaction(['originalTransactionId' => '2000000000002001']),
        ])
            ->assertOk()
            ->assertJsonPath('data.entitled', true)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'original_transaction_id' => '2000000000002001',
        ]);
    }

    #[Test]
    public function it_rejects_an_invalid_signed_transaction(): void
    {
        $fake = $this->fakeAppStoreVerifier();
        $fake->rejectAll = true;
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/subscriptions/verify', ['signed_transaction' => 'garbage'])
            ->assertStatus(422);
    }

    #[Test]
    public function it_conflicts_when_the_transaction_belongs_to_another_user(): void
    {
        $this->fakeAppStoreVerifier();
        $owner = User::factory()->create();
        Subscription::factory()->for($owner)->create(['original_transaction_id' => '2000000000002002']);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/subscriptions/verify', [
            'signed_transaction' => $this->signedTransaction(['originalTransactionId' => '2000000000002002']),
        ])->assertStatus(409);
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->postJson('/api/v1/subscriptions/verify', ['signed_transaction' => 'x'])
            ->assertUnauthorized();
    }
}
