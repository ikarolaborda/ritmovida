<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\BodyComposition;
use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EnergyBalanceHistoryControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithBaseline(): User
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 80_000,
            'measured_at' => now()->subDays(120),
        ]);

        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'bmr_kcal' => 2_000,
        ]);

        return $user;
    }

    #[Test]
    public function it_returns_the_full_history_payload_for_a_free_user(): void
    {
        $user = $this->userWithBaseline();

        $food = Food::factory()->create(['kcal_per_100g' => 1_500]);

        for ($daysAgo = 1; $daysAgo <= 8; $daysAgo++) {
            $meal = Meal::factory()->for($user)->create(['logged_at' => now()->subDays($daysAgo)->setTime(12, 0)]);
            MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 100]);
        }

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/energy-balance/history')
            ->assertOk()
            ->assertJsonPath('data.window_days', 30)
            ->assertJsonPath('data.summary.trend_available', true)
            ->assertJsonPath('data.summary.eligible_days', 8)
            ->assertJsonPath('data.summary.avg_daily_balance_kcal', -500)
            ->assertJsonPath('data.goal.goal_budget_available', false)
            ->assertJsonPath('data.today.available', true)
            ->assertJsonPath('data.today.required_deficit_basis', 'default')
            ->assertJsonStructure([
                'data' => [
                    'timezone',
                    'window_days',
                    'generated_at',
                    'days' => [['date', 'food_kcal', 'exercise_kcal', 'movement_kcal', 'bmr_kcal', 'balance_kcal', 'balance_available', 'is_deficit', 'has_food']],
                    'summary' => ['logged_days', 'eligible_days', 'trend_available', 'insufficient_data_reason', 'avg_daily_balance_kcal', 'weekly_kg_rate', 'projected_30d_kg'],
                    'goal' => ['goal_budget_available', 'target_kg', 'ends_on', 'required_daily_deficit_kcal', 'eta_date'],
                    'today' => ['available', 'food_so_far_kcal', 'burn_so_far_kcal', 'required_deficit_kcal', 'required_deficit_basis', 'remaining_kcal', 'exercise_hours_to_offset'],
                ],
            ]);

        $this->assertCount(30, $response->json('data.days'));
    }

    #[Test]
    public function it_clamps_the_days_parameter(): void
    {
        $user = $this->userWithBaseline();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/energy-balance/history?days=365')
            ->assertOk()
            ->assertJsonPath('data.window_days', 90);

        $this->getJson('/api/v1/energy-balance/history?days=2')
            ->assertOk()
            ->assertJsonPath('data.window_days', 7);
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->getJson('/api/v1/energy-balance/history')->assertUnauthorized();
    }
}
