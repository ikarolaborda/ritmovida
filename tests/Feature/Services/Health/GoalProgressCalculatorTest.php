<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Health;

use App\Models\BodyComposition;
use App\Models\Goal;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use App\Services\Health\GoalProgressCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GoalProgressCalculatorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_reports_a_point_metric_as_current_state_with_no_bar(): void
    {
        $user = User::factory()->create();
        ScaleReading::factory()->for($user)->create(['weight_g' => 80_000, 'measured_at' => now()->subDay()]);
        ScaleReading::factory()->for($user)->create(['weight_g' => 78_000, 'measured_at' => now()]);

        $goal = Goal::factory()->for($user)->create(['type' => 'weight', 'target_value' => 75, 'period' => 'monthly']);

        $p = app(GoalProgressCalculator::class)->forGoal($goal);

        $this->assertSame(78.0, $p['current_value']);
        $this->assertNull($p['progress_percent']);
        $this->assertSame('lower_is_better', $p['direction']);
        $this->assertFalse($p['achieved']);
        $this->assertSame(3.0, $p['delta']);
    }

    #[Test]
    public function it_marks_a_point_metric_achieved_when_at_or_below_target(): void
    {
        $user = User::factory()->create();
        ScaleReading::factory()->for($user)->create(['weight_g' => 74_000, 'measured_at' => now()]);

        $goal = Goal::factory()->for($user)->create(['type' => 'weight', 'target_value' => 75, 'period' => 'monthly']);

        $this->assertTrue(app(GoalProgressCalculator::class)->forGoal($goal)['achieved']);
    }

    #[Test]
    public function it_reports_muscle_mass_progress_from_the_latest_composition(): void
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 91_000, 'measured_at' => now()]);
        BodyComposition::factory()->for($user)->for($reading)->create(['muscle_mass_g' => 54_810]);

        $goal = Goal::factory()->for($user)->create(['type' => 'muscle_mass', 'target_value' => 58, 'period' => 'monthly']);

        $p = app(GoalProgressCalculator::class)->forGoal($goal);

        $this->assertSame(54.81, $p['current_value']);
        $this->assertSame('higher_is_better', $p['direction']);
        $this->assertFalse($p['achieved']);
        $this->assertSame('kg', $p['unit']);
    }

    #[Test]
    public function it_marks_a_muscle_mass_goal_achieved_when_at_or_above_target(): void
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 91_000, 'measured_at' => now()]);
        BodyComposition::factory()->for($user)->for($reading)->create(['muscle_mass_g' => 58_500]);

        $goal = Goal::factory()->for($user)->create(['type' => 'muscle_mass', 'target_value' => 58, 'period' => 'monthly']);

        $this->assertTrue(app(GoalProgressCalculator::class)->forGoal($goal)['achieved']);
    }

    #[Test]
    public function it_reports_an_accumulate_metric_with_a_capped_percent(): void
    {
        $user = User::factory()->create();
        Workout::factory()->for($user)->count(2)->create(['started_at' => now()]);

        $goal = Goal::factory()->for($user)->create(['type' => 'workout_frequency', 'target_value' => 3, 'period' => 'weekly']);

        $p = app(GoalProgressCalculator::class)->forGoal($goal);

        $this->assertSame(2.0, $p['current_value']);
        $this->assertSame(67, $p['progress_percent']);
        $this->assertSame('higher_is_better', $p['direction']);
        $this->assertFalse($p['achieved']);
    }
}
