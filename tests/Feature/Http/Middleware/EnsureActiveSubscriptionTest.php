<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class EnsureActiveSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const string AI_ROUTE = '/api/v1/workouts/suggest';

    private const array AI_BODY = ['focus' => 'upper body'];

    protected function setUp(): void
    {
        parent::setUp();

        // This suite gates the AI route, not the model. Fake the LLM so an allowed request never
        // makes a live OpenAI call (which otherwise times out and flakes the "allowed" assertions).
        config(['prism.providers.openai.api_key' => 'test-key']);
        Prism::fake([
            StructuredResponseFake::make()->withStructured(['items' => []]),
        ]);
    }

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
    public function it_allows_an_apple_subscribed_user_when_enforced(): void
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

    /**
     * Cross-platform: a subscription bought on the web (Paddle) must clear this gate on the mobile
     * API — the gate reads the provider-agnostic spine, not the Apple service alone. Without this a
     * web subscriber would be wrongly denied AI on the phone.
     */
    #[Test]
    public function it_allows_a_paddle_web_subscriber_on_the_mobile_api_when_enforced(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.products' => ['aerolambda.tech.heartbeatapp.pro.monthly'],
            'heartbeat.subscriptions.grandfather_before' => null,
        ]);
        $user = User::factory()->create();
        $user->customer()->create(['paddle_id' => 'ctm_gate', 'name' => $user->name, 'email' => $user->email]);
        $user->subscriptions()->create(['type' => 'default', 'paddle_id' => 'sub_gate', 'status' => 'active']);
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
