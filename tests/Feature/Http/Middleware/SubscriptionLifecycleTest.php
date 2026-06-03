<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

/**
 * Exercises the Paddle (web) subscription lifecycle through the live gate + the provider-agnostic
 * spine: which Cashier statuses keep AI access open and which close it once enforcement is on.
 *
 * Entitlement keys off Cashier's subscribed()/valid(): a default subscription that is trialing or
 * active is valid. This Cashier build defaults Cashier::$deactivatePastDue = true, so a past_due
 * subscription is NOT valid — a failed renewal closes access immediately rather than carrying a
 * dunning grace. Cancellation grace is modelled the way Cashier actually stores it — status stays
 * 'active' with a future ends_at until the period ends, then the webhook flips it to 'canceled' — so
 * valid() never needs to consult onGracePeriod() separately. canceled / paused / no-subscription-yet
 * are not valid.
 */
final class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const string AI_ROUTE = '/api/v1/workouts/suggest';

    private const array AI_BODY = ['focus' => 'upper body'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.products' => ['aerolambda.tech.heartbeatapp.pro.monthly'],
            'heartbeat.subscriptions.grandfather_before' => null,
        ]);

        // The allowed branch hits the real AI action; fake the LLM so it never makes a live call.
        config(['prism.providers.openai.api_key' => 'test-key']);
        Prism::fake([
            StructuredResponseFake::make()->withStructured(['items' => []]),
        ]);
    }

    private function actingAsPaddleSubscriber(string $status, ?string $endsAt = null): User
    {
        $user = User::factory()->create();
        $user->customer()->create(['paddle_id' => 'ctm_'.$status, 'name' => $user->name, 'email' => $user->email]);
        $user->subscriptions()->create([
            'type' => 'default',
            'paddle_id' => 'sub_'.$status,
            'status' => $status,
            'ends_at' => $endsAt,
        ]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function assertAiAllowed(): void
    {
        $this->postJson(self::AI_ROUTE, self::AI_BODY)->assertOk();
    }

    private function assertAiBlocked(): void
    {
        $this->postJson(self::AI_ROUTE, self::AI_BODY)
            ->assertStatus(402)
            ->assertJsonPath('error', 'subscription_required');
    }

    #[Test]
    public function an_active_subscription_keeps_ai_access(): void
    {
        $this->actingAsPaddleSubscriber('active');

        $this->assertAiAllowed();
    }

    #[Test]
    public function a_trialing_subscription_keeps_ai_access(): void
    {
        $this->actingAsPaddleSubscriber('trialing');

        $this->assertAiAllowed();
    }

    #[Test]
    public function a_past_due_subscription_loses_ai_access_under_this_cashier_default(): void
    {
        // This Cashier build defaults Cashier::$deactivatePastDue = true, so valid() excludes
        // past_due: a failed renewal closes AI access immediately. (If we ever want a dunning grace,
        // call Cashier::keepPastDueSubscriptionsActive() in a provider and flip this expectation.)
        $this->actingAsPaddleSubscriber('past_due');

        $this->assertAiBlocked();
    }

    #[Test]
    public function a_subscription_cancelled_into_its_grace_period_keeps_ai_access(): void
    {
        // Grace = still 'active' with a future ends_at (how cancel() stores it); access holds until
        // the period ends and the webhook later flips the row to 'canceled'.
        $this->actingAsPaddleSubscriber('active', now()->addDays(5)->toIso8601String());

        $this->assertAiAllowed();
    }

    #[Test]
    public function a_canceled_subscription_loses_ai_access(): void
    {
        $this->actingAsPaddleSubscriber('canceled', now()->subDay()->toIso8601String());

        $this->assertAiBlocked();
    }

    #[Test]
    public function a_refunded_subscription_canceled_immediately_loses_ai_access(): void
    {
        // A refund cancels immediately: status 'canceled' with no remaining grace.
        $this->actingAsPaddleSubscriber('canceled');

        $this->assertAiBlocked();
    }

    #[Test]
    public function a_paused_subscription_loses_ai_access(): void
    {
        $this->actingAsPaddleSubscriber('paused');

        $this->assertAiBlocked();
    }

    #[Test]
    public function a_user_awaiting_the_webhook_has_no_subscription_yet_and_is_blocked(): void
    {
        // Checkout returned but the async webhook has not written the subscription row yet: a
        // customer exists, but there is no subscription to validate, so the gate denies (the /plan
        // page surfaces a "pending" state for this window — see the plan page test).
        $user = User::factory()->create();
        $user->customer()->create(['paddle_id' => 'ctm_pending', 'name' => $user->name, 'email' => $user->email]);
        Sanctum::actingAs($user);

        $this->assertAiBlocked();
    }
}
