<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Workouts;

use App\Actions\Workouts\SuggestWorkout;
use App\Models\Exercise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class SuggestWorkoutTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_resolves_known_exercises_and_flags_unknown_ones(): void
    {
        $running = Exercise::factory()->create(['name' => 'Running (6 mph)', 'met' => 9.8]);

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['exercise_name' => 'treadmill run', 'category' => 'cardio', 'duration_min' => 20, 'reps' => 0, 'rationale' => 'warm up'],
                    ['exercise_name' => 'Moon walking lunges', 'category' => 'strength', 'duration_min' => 10, 'reps' => 12, 'rationale' => 'legs'],
                    ['exercise_name' => '', 'category' => 'cardio', 'duration_min' => 5, 'reps' => 0, 'rationale' => 'blank'],
                ],
            ]),
        ]);

        $rows = app(SuggestWorkout::class)->execute('quick session');

        $this->assertCount(2, $rows);

        $this->assertSame($running->id, $rows[0]['exercise_id']);
        $this->assertSame('Running (6 mph)', $rows[0]['name']);
        $this->assertSame(20.0, $rows[0]['minutes']);

        $this->assertNull($rows[1]['exercise_id']);
        $this->assertSame('Moon walking lunges', $rows[1]['name']);
        $this->assertSame(12, $rows[1]['reps']);
    }
}
