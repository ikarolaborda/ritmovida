<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Health;

use App\Models\BodyComposition;
use App\Models\DailyLog;
use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use App\Services\Health\EnergyBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EnergyBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): EnergyBalanceService
    {
        return app(EnergyBalanceService::class);
    }

    /**
     * Gives the user a most-recent body composition carrying the BMR the balance
     * is computed against.
     */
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

    private function logMealKcal(User $user, int $kcal): void
    {
        $food = Food::factory()->create(['kcal_per_100g' => $kcal]);
        $meal = Meal::factory()->for($user)->create(['logged_at' => now()]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 100]);
    }

    #[Test]
    public function it_computes_a_true_energy_balance_from_food_exercise_movement_and_bmr(): void
    {
        $user = $this->userWithBmr(1_500);
        $this->logMealKcal($user, 1_800);

        Workout::factory()->for($user)->create(['started_at' => now(), 'calories_kcal' => 400]);
        DailyLog::factory()->for($user)->create([
            'logged_on' => now()->toDateString(),
            'active_energy_kcal' => 300,
        ]);

        $balance = $this->service()->forUser($user);

        $this->assertSame(1_800, $balance->foodKcal);
        $this->assertSame(400, $balance->exerciseKcal);
        $this->assertSame(300, $balance->movementKcal);
        $this->assertSame(1_500, $balance->bmrKcal);
        // 1800 - (1500 + 400 + 300) = -400 -> a deficit.
        $this->assertSame(-400, $balance->balanceKcal);
        $this->assertTrue($balance->isDeficit());
    }

    #[Test]
    public function it_nets_healthkit_workout_energy_out_of_movement_to_avoid_double_counting(): void
    {
        $user = $this->userWithBmr(1_500);

        // A HealthKit workout's active energy is ALSO inside the daily Move total,
        // so movement must exclude it: 1000 total - 400 HK workout = 600 movement.
        Workout::factory()->for($user)->healthKit()->create(['started_at' => now(), 'calories_kcal' => 400]);
        DailyLog::factory()->for($user)->create([
            'logged_on' => now()->toDateString(),
            'active_energy_kcal' => 1_000,
        ]);

        $balance = $this->service()->forUser($user);

        $this->assertSame(400, $balance->exerciseKcal);
        $this->assertSame(400, $balance->healthkitWorkoutKcal);
        $this->assertSame(600, $balance->movementKcal);
        // Total active counts each kcal once: 400 exercise + 600 movement = 1000.
        $this->assertSame(1_000, $balance->activeKcal());
    }

    #[Test]
    public function it_does_not_subtract_manual_workout_energy_from_movement(): void
    {
        $user = $this->userWithBmr(1_500);

        // A manual/MET workout is NOT part of the Apple Move total, so it must not
        // be netted out: movement stays the full daily total.
        Workout::factory()->for($user)->create(['started_at' => now(), 'calories_kcal' => 400, 'source' => null]);
        DailyLog::factory()->for($user)->create([
            'logged_on' => now()->toDateString(),
            'active_energy_kcal' => 300,
        ]);

        $balance = $this->service()->forUser($user);

        $this->assertSame(0, $balance->healthkitWorkoutKcal);
        $this->assertSame(300, $balance->movementKcal);
        $this->assertSame(700, $balance->activeKcal());
    }

    #[Test]
    public function it_clamps_movement_to_zero_when_active_energy_is_below_healthkit_workout_energy(): void
    {
        $user = $this->userWithBmr(1_500);

        Workout::factory()->for($user)->healthKit()->create(['started_at' => now(), 'calories_kcal' => 500]);
        DailyLog::factory()->for($user)->create([
            'logged_on' => now()->toDateString(),
            'active_energy_kcal' => 300,
        ]);

        $balance = $this->service()->forUser($user);

        $this->assertSame(0, $balance->movementKcal);
    }

    #[Test]
    public function it_treats_a_missing_daily_log_as_zero_movement(): void
    {
        $user = $this->userWithBmr(1_500);

        $balance = $this->service()->forUser($user);

        $this->assertSame(0, $balance->movementKcal);
    }

    #[Test]
    public function it_returns_an_unavailable_balance_when_bmr_is_missing(): void
    {
        $user = User::factory()->create();
        $this->logMealKcal($user, 1_800);
        Workout::factory()->for($user)->create(['started_at' => now(), 'calories_kcal' => 400]);

        $balance = $this->service()->forUser($user);

        $this->assertNull($balance->bmrKcal);
        $this->assertNull($balance->balanceKcal);
        $this->assertFalse($balance->balanceAvailable());
        // The deterministic component figures are still present.
        $this->assertSame(1_800, $balance->foodKcal);
        $this->assertSame(400, $balance->exerciseKcal);
    }

    #[Test]
    public function it_scopes_the_day_window_to_the_configured_timezone(): void
    {
        config(['heartbeat.timezone' => 'America/Sao_Paulo']);

        // 2026-06-06 12:00 UTC = 09:00 in Sao Paulo (UTC-3). The local day runs
        // 2026-06-06 03:00 UTC .. 2026-06-07 02:59 UTC.
        Carbon::setTestNow(Carbon::parse('2026-06-06 12:00:00', 'UTC'));

        $user = $this->userWithBmr(1_500);

        $food = Food::factory()->create(['kcal_per_100g' => 500]);

        // Inside today's local window (01:00 local Jun 6).
        $todayMeal = Meal::factory()->for($user)->create(['logged_at' => Carbon::parse('2026-06-06 04:00:00', 'UTC')]);
        MealItem::factory()->create(['meal_id' => $todayMeal->id, 'food_id' => $food->id, 'grams' => 100]);

        // Before the window (23:00 local Jun 5) — must be excluded.
        $yesterdayMeal = Meal::factory()->for($user)->create(['logged_at' => Carbon::parse('2026-06-06 02:00:00', 'UTC')]);
        MealItem::factory()->create(['meal_id' => $yesterdayMeal->id, 'food_id' => $food->id, 'grams' => 100]);

        $balance = $this->service()->forUser($user);

        $this->assertSame(500, $balance->foodKcal);

        Carbon::setTestNow();
    }
}
