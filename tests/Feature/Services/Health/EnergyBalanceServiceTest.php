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

    private function logMealKcalOn(User $user, int $kcal, Carbon $when): void
    {
        $food = Food::factory()->create(['kcal_per_100g' => $kcal]);
        $meal = Meal::factory()->for($user)->create(['logged_at' => $when]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 100]);
    }

    #[Test]
    public function it_builds_a_day_by_day_history_bucketed_on_local_days(): void
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 70_000,
            'measured_at' => now()->subDays(20),
        ]);
        BodyComposition::factory()->for($user)->create(['scale_reading_id' => $reading->id, 'bmr_kcal' => 1_500]);

        $this->logMealKcalOn($user, 1_200, now()->subDays(2));
        $this->logMealKcalOn($user, 1_800, now());
        Workout::factory()->for($user)->create(['started_at' => now()->subDays(2), 'calories_kcal' => 300, 'source' => null]);

        $history = $this->service()->historyForUser($user, 7);

        $this->assertSame(7, $history->windowDays);
        $this->assertCount(7, $history->days);

        $twoDaysAgo = $history->days[4];
        $this->assertSame(now()->subDays(2)->toDateString(), $twoDaysAgo->date);
        $this->assertSame(1_200, $twoDaysAgo->balance->foodKcal);
        $this->assertSame(300, $twoDaysAgo->balance->exerciseKcal);
        // 1200 - (1500 + 300) = -600.
        $this->assertSame(-600, $twoDaysAgo->balance->balanceKcal);

        $today = $history->today();
        $this->assertSame(now()->toDateString(), $today->date);
        $this->assertSame(1_800, $today->balance->foodKcal);

        // A day with nothing logged still appears, with the known BMR.
        $emptyDay = $history->days[0];
        $this->assertSame(0, $emptyDay->balance->foodKcal);
        $this->assertFalse($emptyDay->hasFood());
        $this->assertTrue($emptyDay->balance->balanceAvailable());
    }

    #[Test]
    public function it_uses_the_bmr_known_at_each_day_end_in_history(): void
    {
        $user = User::factory()->create();

        $older = ScaleReading::factory()->for($user)->create([
            'weight_g' => 72_000,
            'measured_at' => now()->subDays(5),
        ]);
        BodyComposition::factory()->for($user)->create(['scale_reading_id' => $older->id, 'bmr_kcal' => 1_500]);

        $newer = ScaleReading::factory()->for($user)->create([
            'weight_g' => 70_000,
            'measured_at' => now()->subDays(1),
        ]);
        BodyComposition::factory()->for($user)->create(['scale_reading_id' => $newer->id, 'bmr_kcal' => 1_600]);

        $history = $this->service()->historyForUser($user, 10);

        $byDate = [];

        foreach ($history->days as $day) {
            $byDate[$day->date] = $day->balance->bmrKcal;
        }

        // Before the first reading there is no BMR at all — balance honestly unknown.
        $this->assertNull($byDate[now()->subDays(8)->toDateString()]);
        // Between the readings, history keeps the BMR known on that day.
        $this->assertSame(1_500, $byDate[now()->subDays(3)->toDateString()]);
        // From the newer reading onward, the newer BMR applies.
        $this->assertSame(1_600, $byDate[now()->toDateString()]);
    }

    #[Test]
    public function it_nets_healthkit_workout_energy_per_day_in_history(): void
    {
        $user = $this->userWithBmr(1_500);

        Workout::factory()->for($user)->healthKit()->create(['started_at' => now()->subDays(1), 'calories_kcal' => 400]);
        DailyLog::factory()->for($user)->create([
            'logged_on' => now()->subDays(1)->toDateString(),
            'active_energy_kcal' => 1_000,
        ]);
        DailyLog::factory()->for($user)->create([
            'logged_on' => now()->toDateString(),
            'active_energy_kcal' => 300,
        ]);

        $history = $this->service()->historyForUser($user, 7);

        $yesterday = $history->days[5];
        $this->assertSame(400, $yesterday->balance->exerciseKcal);
        // Yesterday's Move total nets out only yesterday's HealthKit workout.
        $this->assertSame(600, $yesterday->balance->movementKcal);

        // Today's Move total has no workout to net out.
        $this->assertSame(300, $history->today()->balance->movementKcal);
    }

    #[Test]
    public function it_clamps_the_history_window_to_between_7_and_90_days(): void
    {
        $user = User::factory()->create();

        $this->assertSame(7, $this->service()->historyForUser($user, 1)->windowDays);
        $this->assertSame(90, $this->service()->historyForUser($user, 365)->windowDays);
    }
}
