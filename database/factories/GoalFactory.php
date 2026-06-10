<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GoalPeriodEnum;
use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Goal>
 */
class GoalFactory extends Factory
{
    protected $model = Goal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(GoalTypeEnum::cases());

        return [
            'user_id' => User::factory(),
            'type' => $type->value,
            'target_value' => match ($type) {
                GoalTypeEnum::Weight => fake()->randomFloat(2, 50, 100),
                GoalTypeEnum::BodyFat => fake()->randomFloat(2, 10, 25),
                GoalTypeEnum::MuscleMass => fake()->randomFloat(2, 35, 65),
                GoalTypeEnum::Steps => fake()->numberBetween(5_000, 15_000),
                GoalTypeEnum::Calories => fake()->numberBetween(1_500, 3_000),
                GoalTypeEnum::Sleep => fake()->numberBetween(360, 540),
                GoalTypeEnum::Water => fake()->numberBetween(1_500, 3_500),
                GoalTypeEnum::WorkoutFrequency => fake()->numberBetween(2, 6),
            },
            'period' => fake()->randomElement(GoalPeriodEnum::cases())->value,
            'starts_on' => now()->subDays(fake()->numberBetween(0, 30))->toDateString(),
            'ends_on' => null,
            'status' => GoalStatusEnum::Active->value,
        ];
    }
}
