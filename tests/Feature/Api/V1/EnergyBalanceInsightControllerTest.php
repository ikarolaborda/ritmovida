<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\BodyComposition;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

final class EnergyBalanceInsightControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithBmr(): User
    {
        $user = User::factory()->create();
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 70_000, 'measured_at' => now()]);
        BodyComposition::factory()->for($user)->create(['scale_reading_id' => $reading->id, 'bmr_kcal' => 1_500]);

        return $user;
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->postJson('/api/v1/energy-balance/insight')->assertUnauthorized();
    }

    #[Test]
    public function it_reports_ai_unavailable_when_no_key_is_configured(): void
    {
        config(['prism.providers.openai.api_key' => null]);
        Sanctum::actingAs($this->userWithBmr());

        $this->postJson('/api/v1/energy-balance/insight')
            ->assertOk()
            ->assertJsonPath('data.ai_available', false)
            ->assertJsonPath('data.insight', null);

        $this->assertDatabaseCount('ai_usages', 0);
    }

    #[Test]
    public function it_returns_an_insight_and_records_one_usage_on_success(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);
        Prism::fake([TextResponseFake::make()->withText('Solid deficit today — keep it up.')]);

        Sanctum::actingAs($this->userWithBmr());

        $this->postJson('/api/v1/energy-balance/insight')
            ->assertOk()
            ->assertJsonPath('data.ai_available', true)
            ->assertJsonPath('data.insight', 'Solid deficit today — keep it up.');

        $this->assertDatabaseCount('ai_usages', 1);
        $this->assertDatabaseHas('ai_usages', ['feature' => 'energy_insight']);
    }

    #[Test]
    public function it_reports_balance_unavailable_without_a_bmr(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/energy-balance/insight')
            ->assertOk()
            ->assertJsonPath('data.ai_available', true)
            ->assertJsonPath('data.insight', null)
            ->assertJsonPath('data.balance_available', false);

        $this->assertDatabaseCount('ai_usages', 0);
    }

    #[Test]
    public function it_blocks_with_429_when_the_quota_is_exhausted(): void
    {
        config([
            'prism.providers.openai.api_key' => 'test-key',
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.paid.energy_insight_limit' => 0,
        ]);

        // A comped (entitled) user clears the subscribed gate but is still held to the EnergyInsight
        // fair-use cap; with the cap at 0 the very first call is blocked.
        $user = $this->userWithBmr();
        $user->subscription_comped_at = now();
        $user->save();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/energy-balance/insight')
            ->assertStatus(429);

        $this->assertDatabaseCount('ai_usages', 0);
    }
}
