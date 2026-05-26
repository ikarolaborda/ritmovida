<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Health;

use App\Models\ScaleReading;
use App\Models\User;
use App\Services\Health\WorkoutCalorieCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WorkoutCalorieCalculatorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_computes_kcal_from_met_duration_and_bodyweight(): void
    {
        $calc = new WorkoutCalorieCalculator;

        // 8 MET × 3.5 × 80 kg / 200 × 30 min = 336 kcal.
        $kcal = $calc->totalKcal([
            ['met' => 8.0, 'duration_s' => 1800],
        ], 80_000);

        $this->assertSame(336, $kcal);
    }

    #[Test]
    public function it_ignores_sets_without_active_duration(): void
    {
        $calc = new WorkoutCalorieCalculator;

        $kcal = $calc->totalKcal([
            ['met' => 6.0, 'duration_s' => 0],
            ['met' => 8.0, 'duration_s' => 600],
        ], 70_000);

        // Only the second set counts: 8 × 3.5 × 70 / 200 × 10 = 98.
        $this->assertSame(98, $kcal);
    }

    #[Test]
    public function it_uses_the_latest_reading_at_or_before_the_workout_and_never_a_future_one(): void
    {
        $calc = new WorkoutCalorieCalculator;
        $user = User::factory()->create();
        $at = CarbonImmutable::parse('2026-05-20 12:00');

        ScaleReading::factory()->for($user)->create(['weight_g' => 70_000, 'measured_at' => $at->subDays(5)]);
        ScaleReading::factory()->for($user)->create(['weight_g' => 82_000, 'measured_at' => $at->subDay()]);
        ScaleReading::factory()->for($user)->create(['weight_g' => 90_000, 'measured_at' => $at->addDay()]);

        $this->assertSame(82_000, $calc->bodyweightGramsFor($user, $at));
    }

    #[Test]
    public function it_returns_null_bodyweight_when_no_reading_exists(): void
    {
        $calc = new WorkoutCalorieCalculator;
        $user = User::factory()->create();

        $this->assertNull($calc->bodyweightGramsFor($user, CarbonImmutable::now()));
        $this->assertSame(70_000, $calc->fallbackBodyweightGrams());
    }
}
