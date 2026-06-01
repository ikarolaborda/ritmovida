<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EnsureActiveSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const string AI_ROUTE = '/api/v1/workouts/suggest';

    private const array AI_BODY = ['focus' => 'upper body'];

    #[Test]
    public function it_allows_ai_routes_when_enforcement_is_off(): void
    {
        config(['heartbeat.subscriptions.enforce' => false]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(self::AI_ROUTE, self::AI_BODY)->assertOk();
    }

    #[Test]
    public function it_blocks_an_unentitled_user_with_402_when_enforced(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.products' => ['aerolambda.tech.heartbeatapp.pro.monthly'],
            'heartbeat.subscriptions.grandfather_before' => null,
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(self::AI_ROUTE, self::AI_BODY)
            ->assertStatus(402)
            ->assertJsonPath('error', 'subscription_required');
    }

    #[Test]
    public function it_allows_an_entitled_user_when_enforced(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.products' => ['aerolambda.tech.heartbeatapp.pro.monthly'],
            'heartbeat.subscriptions.grandfather_before' => null,
        ]);
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->postJson(self::AI_ROUTE, self::AI_BODY)->assertOk();
    }

    #[Test]
    public function it_allows_a_grandfathered_user_when_enforced(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.products' => ['aerolambda.tech.heartbeatapp.pro.monthly'],
            'heartbeat.subscriptions.grandfather_before' => now()->addDay()->toIso8601String(),
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(self::AI_ROUTE, self::AI_BODY)->assertOk();
    }

    #[Test]
    public function it_allows_when_no_products_are_configured_even_if_enforced(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.products' => [],
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(self::AI_ROUTE, self::AI_BODY)->assertOk();
    }
}
