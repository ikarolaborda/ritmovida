<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\Workout;
use App\Models\WorkoutSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkoutSet>
 */
class WorkoutSetFactory extends Factory
{
    protected $model = WorkoutSet::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workout_id' => Workout::factory(),
            'exercise_id' => Exercise::factory(),
            'reps' => fake()->optional()->numberBetween(1, 20),
            'weight_g' => fake()->optional()->numberBetween(5_000, 120_000),
            'duration_s' => fake()->optional()->numberBetween(30, 1_800),
            'distance_m' => fake()->optional()->numberBetween(100, 20_000),
        ];
    }
}
