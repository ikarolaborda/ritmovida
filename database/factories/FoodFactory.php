<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Food;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Food>
 */
class FoodFactory extends Factory
{
    protected $model = Food::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'brand' => fake()->optional()->company(),
            'kcal_per_100g' => fake()->numberBetween(40, 600),
            'protein_g_per_100g' => fake()->randomFloat(2, 0, 35),
            'carbs_g_per_100g' => fake()->randomFloat(2, 0, 80),
            'fat_g_per_100g' => fake()->randomFloat(2, 0, 50),
            'fiber_g_per_100g' => fake()->randomFloat(2, 0, 15),
        ];
    }
}
