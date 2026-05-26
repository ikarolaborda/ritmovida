<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Workouts;

use App\Actions\Workouts\LogWorkout;
use App\Models\Exercise;
use App\Models\ScaleReading;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LogWorkoutTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_logs_a_workout_and_snapshots_calories_from_the_bodyweight_at_that_time(): void
    {
        $user = User::factory()->create();
        $exercise = Exercise::factory()->create(['name' => 'Running (6 mph)', 'met' => 8.0]);
        ScaleReading::factory()->for($user)->create(['weight_g' => 80_000, 'measured_at' => CarbonImmutable::parse('2026-05-26 07:00')]);

        $workout = app(LogWorkout::class)->execute(
            user: $user,
            startedAt: '2026-05-26T08:00',
            perceivedExertion: 6,
            notes: 'morning run',
            sets: [
                ['exercise_id' => $exercise->id, 'minutes' => 30, 'reps' => null, 'weight_kg' => ''],
            ],
        );

        $this->assertDatabaseHas('workouts', [
            'id' => $workout->id,
            'user_id' => $user->id,
            'calories_kcal' => 336,
            'bodyweight_g_used' => 80_000,
        ]);
        $this->assertDatabaseHas('workout_sets', ['workout_id' => $workout->id, 'exercise_id' => $exercise->id, 'duration_s' => 1800]);
    }

    #[Test]
    public function it_falls_back_to_a_default_bodyweight_when_no_reading_exists(): void
    {
        $user = User::factory()->create();
        $exercise = Exercise::factory()->create(['met' => 8.0]);

        $workout = app(LogWorkout::class)->execute(
            user: $user,
            startedAt: '2026-05-26T08:00',
            perceivedExertion: null,
            notes: null,
            sets: [
                ['exercise_id' => $exercise->id, 'minutes' => 10, 'reps' => null, 'weight_kg' => ''],
            ],
        );

        // 8 × 3.5 × 70 / 200 × 10 = 98, and provenance is null (fallback used).
        $this->assertSame(98, (int) $workout->calories_kcal);
        $this->assertNull($workout->bodyweight_g_used);
    }

    #[Test]
    public function it_skips_rows_without_a_valid_exercise(): void
    {
        $user = User::factory()->create();

        $workout = app(LogWorkout::class)->execute(
            user: $user,
            startedAt: '2026-05-26T08:00',
            perceivedExertion: null,
            notes: null,
            sets: [
                ['exercise_id' => 0, 'minutes' => 30, 'reps' => null, 'weight_kg' => ''],
                ['exercise_id' => 999999, 'minutes' => 30, 'reps' => null, 'weight_kg' => ''],
            ],
        );

        $this->assertSame(0, $workout->sets()->count());
        $this->assertSame(0, (int) $workout->calories_kcal);
    }
}
