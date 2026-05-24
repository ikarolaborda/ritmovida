<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MealTypeEnum;
use App\Models\Meal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meal>
 */
class MealFactory extends Factory
{
    protected $model = Meal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => fake()->randomElement(MealTypeEnum::cases())->value,
            'logged_at' => fake()->dateTimeBetween('-7 days', 'now'),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
