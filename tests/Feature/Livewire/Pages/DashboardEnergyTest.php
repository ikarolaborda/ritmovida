<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\BodyComposition;
use App\Models\DailyLog;
use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DashboardEnergyTest extends TestCase
{
    use RefreshDatabase;

    private function userWithBmr(int $bmr): User
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 70_000,
            'measured_at' => now(),
        ]);

        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'bmr_kcal' => $bmr,
        ]);

        return $user;
    }

    #[Test]
    public function it_shows_exercise_movement_and_the_calorie_deficit(): void
    {
        app()->setLocale('en');

        $user = $this->userWithBmr(1_500);
        $this->actingAs($user);

        $food = Food::factory()->create(['kcal_per_100g' => 1_800]);
        $meal = Meal::factory()->for($user)->create(['logged_at' => now()]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 100]);

        Workout::factory()->for($user)->create(['started_at' => now(), 'calories_kcal' => 400, 'source' => null]);
        DailyLog::factory()->for($user)->create(['logged_on' => now()->toDateString(), 'active_energy_kcal' => 300]);

        Volt::test('pages.dashboard')
            ->assertSuccessful()
            ->assertSee('Exercise')
            ->assertSee('Movement')
            ->assertSee('Calorie deficit today')
            ->assertSee('-400');
    }

    #[Test]
    public function it_shows_an_unavailable_balance_without_a_reading(): void
    {
        app()->setLocale('en');

        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->assertSuccessful()
            ->assertSee('Add a scale reading to compute this');
    }

    #[Test]
    public function a_member_with_weight_but_no_profile_is_directed_to_complete_the_profile(): void
    {
        app()->setLocale('en');
        $user = User::factory()->create();
        ScaleReading::factory()->for($user)->create(['weight_g' => 70_000, 'measured_at' => now()]);

        Volt::actingAs($user)->test('pages.dashboard')
            ->assertSee('Complete profile')
            ->assertDontSee('Add a scale reading to compute this');
    }

    #[Test]
    public function equal_intake_and_expenditure_are_shown_as_balanced(): void
    {
        app()->setLocale('en');
        $user = $this->userWithBmr(1_500);
        $food = Food::factory()->create(['kcal_per_100g' => 500]);
        $meal = Meal::factory()->for($user)->create(['logged_at' => now()]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 300]);

        Volt::actingAs($user)->test('pages.dashboard')
            ->assertSee('Balanced')
            ->assertDontSee('Calorie surplus today');
    }

    #[Test]
    public function it_does_not_call_ai_for_the_insight_when_no_api_key_is_configured(): void
    {
        app()->setLocale('en');
        config(['heartbeat.coach.provider' => 'openai']);
        config(['prism.providers.openai.api_key' => null]);

        $user = $this->userWithBmr(1_500);
        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->call('generateInsight')
            ->assertSet('energyInsight', null)
            ->assertSet('insightNotice', 'AI coaching is not configured.');

        $this->assertDatabaseCount('ai_usages', 0);
    }

    #[Test]
    public function it_gates_the_insight_for_a_free_user_over_the_strict_monthly_limit(): void
    {
        app()->setLocale('en');
        config([
            'heartbeat.coach.provider' => 'openai',
            'prism.providers.openai.api_key' => 'sk-test-present',
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.free.energy_insight_limit' => 0,
        ]);

        $user = $this->userWithBmr(1_500);
        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->call('generateInsight')
            ->assertSet('energyInsight', null)
            ->assertSet('insightNotice', 'You have reached your AI usage limit for this month.');

        $this->assertDatabaseCount('ai_usages', 0);
    }

    #[Test]
    public function it_notices_an_incomplete_profile_before_attempting_the_insight(): void
    {
        app()->setLocale('en');
        config(['prism.providers.openai.api_key' => 'sk-test-present']);

        // No scale reading -> no BMR -> balance unavailable, so the insight is
        // short-circuited before any provider/quota work.
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->call('generateInsight')
            ->assertSet('energyInsight', null)
            ->assertSet('insightNotice', 'Complete your profile to unlock the coach insight.');

        $this->assertDatabaseCount('ai_usages', 0);
    }
}
