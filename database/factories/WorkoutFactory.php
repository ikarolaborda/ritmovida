<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WorkoutSourceEnum;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workout>
 */
class WorkoutFactory extends Factory
{
    protected $model = Workout::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startedAt = fake()->dateTimeBetween('-30 days', 'now');

        return [
            'user_id' => User::factory(),
            'started_at' => $startedAt,
            'ended_at' => (clone $startedAt)->modify('+'.fake()->numberBetween(20, 120).' minutes'),
            'perceived_exertion' => fake()->optional()->numberBetween(1, 10),
            'notes' => fake()->optional()->sentence(),
        ];
    }

    /**
     * A HealthKit-imported workout: non-authoritative, calories taken as the
     * device-measured active energy rather than MET-derived.
     */
    public function healthKit(): static
    {
        return $this->state(fn (): array => [
            'source' => WorkoutSourceEnum::HealthKit,
            'bodyweight_g_used' => null,
        ]);
    }
}
