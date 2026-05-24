<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MoodEnum;
use App\Models\DailyLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyLog>
 */
class DailyLogFactory extends Factory
{
    protected $model = DailyLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'logged_on' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'water_ml' => fake()->numberBetween(0, 3500),
            'sleep_minutes' => fake()->numberBetween(0, 600),
            'steps' => fake()->numberBetween(0, 20_000),
            'mood' => fake()->randomElement(MoodEnum::cases())->value,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
