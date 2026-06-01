<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Subscriptions;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SubscriptionStatusControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_entitlement_for_a_subscribed_user(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/subscriptions/status')
            ->assertOk()
            ->assertJsonPath('data.entitled', true)
            ->assertJsonPath('data.status', 'active');
    }

    #[Test]
    public function it_returns_unentitled_for_a_user_without_a_subscription(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/subscriptions/status')
            ->assertOk()
            ->assertJsonPath('data.entitled', false)
            ->assertJsonPath('data.status', null);
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->getJson('/api/v1/subscriptions/status')->assertUnauthorized();
    }
}
