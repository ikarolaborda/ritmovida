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
    public function it_reports_a_web_paddle_subscriber_as_entitled_on_mobile(): void
    {
        // A user who paid on the web via Paddle (no Apple subscription) must read as entitled from the
        // status endpoint the iOS client gates on — via the cross-platform entitlement spine, not the
        // Apple-only source. The Apple display fields are legitimately null for such a user.
        $user = User::factory()->create();
        $user->customer()->create(['paddle_id' => 'ctm_x', 'name' => $user->name, 'email' => $user->email]);
        $user->subscriptions()->create([
            'type' => 'default',
            'paddle_id' => 'sub_x',
            'status' => 'active',
            'ends_at' => null,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/subscriptions/status')
            ->assertOk()
            ->assertJsonPath('data.entitled', true)
            ->assertJsonPath('data.status', null);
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
