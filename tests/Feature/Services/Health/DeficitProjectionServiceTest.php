<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Health;

use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Models\BodyComposition;
use App\Models\Food;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ScaleReading;
use App\Models\User;
use App\Services\Health\DeficitProjection;
use App\Services\Health\DeficitProjectionService;
use App\Services\Health\EnergyBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DeficitProjectionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function project(User $user, int $days = 30): DeficitProjection
    {
        $history = app(EnergyBalanceService::class)->historyForUser($user, $days);

        return app(DeficitProjectionService::class)->forUser($user, $history);
    }

    /**
     * A user whose BMR has been known since well before the window and whose
     * latest weight is 80 kg, so projections have a stable deterministic base.
     */
    private function userWithBaseline(int $bmr = 2_000, int $weightG = 80_000): User
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => $weightG,
            'measured_at' => now()->subDays(120),
        ]);

        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'bmr_kcal' => $bmr,
        ]);

        return $user;
    }

    private function logMealKcalOn(User $user, int $kcal, Carbon $when): void
    {
        $food = Food::factory()->create(['kcal_per_100g' => $kcal]);
        $meal = Meal::factory()->for($user)->create(['logged_at' => $when]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 100]);
    }

    private function logDeficitDays(User $user, int $mealKcal, int $fromDaysAgo, int $toDaysAgo): void
    {
        for ($daysAgo = $fromDaysAgo; $daysAgo <= $toDaysAgo; $daysAgo++) {
            $this->logMealKcalOn($user, $mealKcal, now()->subDays($daysAgo)->setTime(12, 0));
        }
    }

    #[Test]
    public function it_averages_only_days_with_food_logged(): void
    {
        $user = $this->userWithBaseline(2_000);

        // 10 logged days at a clean -500 balance; the other 20 days stay empty.
        $this->logDeficitDays($user, 1_500, 1, 10);

        $projection = $this->project($user);

        $this->assertTrue($projection->trendAvailable);
        $this->assertSame(10, $projection->eligibleDays);
        // Empty days would have dragged this toward -2000; exclusion keeps it exact.
        $this->assertSame(-500, $projection->avgDailyBalanceKcal);
        $this->assertSame(-0.45, $projection->weeklyKgRate);
        $this->assertSame(-1.95, $projection->projected30dKg);
    }

    #[Test]
    public function it_withholds_the_trend_below_seven_logged_days(): void
    {
        $user = $this->userWithBaseline();
        $this->logDeficitDays($user, 1_500, 1, 5);

        $projection = $this->project($user);

        $this->assertFalse($projection->trendAvailable);
        $this->assertSame('not_enough_logged_days', $projection->insufficientDataReason);
        $this->assertNull($projection->avgDailyBalanceKcal);
        $this->assertNull($projection->etaDate);
    }

    #[Test]
    public function it_withholds_the_trend_when_logged_days_are_not_recent(): void
    {
        $user = $this->userWithBaseline();

        // Eight logged days, but all older than the 21-day recency window.
        $this->logDeficitDays($user, 1_500, 22, 29);

        $projection = $this->project($user);

        $this->assertSame(8, $projection->eligibleDays);
        $this->assertFalse($projection->trendAvailable);
        $this->assertSame('not_enough_logged_days', $projection->insufficientDataReason);
    }

    #[Test]
    public function it_projects_an_eta_toward_an_active_weight_goal(): void
    {
        $user = $this->userWithBaseline(2_000, 80_000);
        $this->logDeficitDays($user, 1_500, 1, 10);

        Goal::factory()->for($user)->create([
            'type' => GoalTypeEnum::Weight,
            'target_value' => 78,
            'status' => GoalStatusEnum::Active,
            'ends_on' => null,
        ]);

        $projection = $this->project($user);

        // (80 - 78) * 7700 / 500 = 30.8 -> 31 days out.
        $this->assertSame(now()->addDays(31)->toDateString(), $projection->etaDate);
        $this->assertSame(78.0, $projection->goalTargetKg);
    }

    #[Test]
    public function it_suppresses_the_eta_on_a_surplus_trend(): void
    {
        $user = $this->userWithBaseline(2_000);
        $this->logDeficitDays($user, 3_000, 1, 10);

        Goal::factory()->for($user)->create([
            'type' => GoalTypeEnum::Weight,
            'target_value' => 78,
            'status' => GoalStatusEnum::Active,
            'ends_on' => null,
        ]);

        $projection = $this->project($user);

        $this->assertTrue($projection->trendAvailable);
        $this->assertSame(1_000, $projection->avgDailyBalanceKcal);
        $this->assertNull($projection->etaDate);
    }

    #[Test]
    public function it_clamps_the_goal_budget_to_a_safe_band(): void
    {
        $user = $this->userWithBaseline(2_000, 80_000);

        $goal = Goal::factory()->for($user)->create([
            'type' => GoalTypeEnum::Weight,
            'target_value' => 78,
            'status' => GoalStatusEnum::Active,
            // 2 kg over 100 days needs only ~154 kcal/day -> clamped up to 250.
            'ends_on' => now()->addDays(100)->toDateString(),
        ]);

        $this->assertSame(250, $this->project($user)->requiredDailyDeficitKcal);

        // 2 kg in 7 days would need ~2200 kcal/day -> clamped down to 1000.
        $goal->ends_on = now()->addDays(7)->toDateString();
        $goal->save();

        $projection = $this->project($user);

        $this->assertTrue($projection->goalBudgetAvailable);
        $this->assertSame(1_000, $projection->requiredDailyDeficitKcal);
        $this->assertSame('goal', $projection->todayRequiredDeficitBasis);
    }

    #[Test]
    public function it_falls_back_to_the_default_deficit_for_todays_budget(): void
    {
        $user = $this->userWithBaseline(2_000);

        $projection = $this->project($user);

        $this->assertFalse($projection->goalBudgetAvailable);
        $this->assertTrue($projection->todayAvailable);
        $this->assertSame('default', $projection->todayRequiredDeficitBasis);
        $this->assertSame(500, $projection->todayRequiredDeficitKcal);
        // Nothing eaten yet: burn so far (BMR 2000) - 500 target = 1500 still available.
        $this->assertSame(1_500, $projection->remainingKcalToday);
        $this->assertNull($projection->exerciseHoursToOffset);
    }

    #[Test]
    public function it_converts_an_overshoot_into_exercise_hours(): void
    {
        $user = $this->userWithBaseline(2_000);
        $this->logMealKcalOn($user, 3_000, now());

        $projection = $this->project($user);

        // 2000 burn - 500 target - 3000 eaten = -1500 -> 1500 / 350 fallback rate.
        $this->assertSame(-1_500, $projection->remainingKcalToday);
        $this->assertSame(4.3, $projection->exerciseHoursToOffset);
    }

    #[Test]
    public function it_marks_today_unavailable_without_a_bmr(): void
    {
        $user = User::factory()->create();
        $this->logMealKcalOn($user, 1_500, now());

        $projection = $this->project($user);

        $this->assertFalse($projection->todayAvailable);
        $this->assertNull($projection->remainingKcalToday);
        $this->assertFalse($projection->trendAvailable);
    }
}
