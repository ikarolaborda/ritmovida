<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Ai\FeatureUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AiQuotaControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'heartbeat.subscriptions.free.estimations_limit' => 10,
            'heartbeat.subscriptions.free.coach_messages_limit' => 15,
            'heartbeat.subscriptions.paid.estimations_limit' => 1000,
            'heartbeat.subscriptions.paid.coach_messages_limit' => 1000,
        ]);
    }

    #[Test]
    public function it_returns_free_tier_quota_per_pool_for_a_free_user(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('api.v1.ai.quota'))
            ->assertOk()
            ->assertJsonPath('data.entitled', false)
            ->assertJsonPath('data.pools.estimations.used', 0)
            ->assertJsonPath('data.pools.estimations.limit', 10)
            ->assertJsonPath('data.pools.estimations.remaining', 10)
            ->assertJsonPath('data.pools.coach_messages.limit', 15)
            ->assertJsonStructure(['data' => ['entitled', 'pools' => ['estimations' => ['used', 'limit', 'remaining', 'reset_at'], 'coach_messages' => ['used', 'limit', 'remaining', 'reset_at']]]]);
    }

    #[Test]
    public function it_returns_paid_limits_and_entitled_for_a_comped_user(): void
    {
        Sanctum::actingAs(User::factory()->create(['subscription_comped_at' => now()]));

        $this->getJson(route('api.v1.ai.quota'))
            ->assertOk()
            ->assertJsonPath('data.entitled', true)
            ->assertJsonPath('data.pools.estimations.limit', 1000);
    }

    #[Test]
    public function it_reflects_recorded_usage_in_the_pool_count(): void
    {
        $user = User::factory()->create();
        (new FeatureUsageService)->recordUsage($user, AiFeatureEnum::MealEstimate, 'a');
        (new FeatureUsageService)->recordUsage($user, AiFeatureEnum::WorkoutSuggest, 'b');
        Sanctum::actingAs($user);

        $this->getJson(route('api.v1.ai.quota'))
            ->assertOk()
            // Meal + workout share the estimations pool.
            ->assertJsonPath('data.pools.estimations.used', 2)
            ->assertJsonPath('data.pools.estimations.remaining', 8);
    }

    #[Test]
    public function it_is_a_pure_read_and_records_no_usage(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('api.v1.ai.quota'))->assertOk();

        $this->assertSame(0, AiUsage::query()->count());
    }
}
