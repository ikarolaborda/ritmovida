<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MealItem>
 */
class MealItemFactory extends Factory
{
    protected $model = MealItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meal_id' => Meal::factory(),
            'food_id' => Food::factory(),
            'grams' => fake()->randomFloat(2, 30, 400),
        ];
    }
}
