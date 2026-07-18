<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ActivityLevelEnum;
use App\Enums\SexEnum;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    protected $model = Profile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'sex' => fake()->randomElement(SexEnum::cases())->value,
            'dob' => fake()->dateTimeBetween('-65 years', '-18 years')->format('Y-m-d'),
            'height_cm' => fake()->numberBetween(150, 200),
            'activity_level' => fake()->randomElement(ActivityLevelEnum::cases())->value,
            'is_diabetic' => false,
            'diabetes_type' => null,
            'target_weight_g' => fake()->numberBetween(55_000, 100_000),
            'target_calories_kcal' => fake()->numberBetween(1_600, 3_200),
            'timezone' => 'UTC',
        ];
    }
}
