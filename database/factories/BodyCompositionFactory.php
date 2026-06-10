<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\BodyComposition;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BodyComposition>
 */
class BodyCompositionFactory extends Factory
{
    protected $model = BodyComposition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $user = User::factory();

        return [
            'user_id' => $user,
            'scale_reading_id' => ScaleReading::factory()->for($user),
            'body_fat_pct' => fake()->randomFloat(2, 8, 35),
            'visceral_fat' => fake()->randomFloat(1, 1, 14),
            'water_pct' => fake()->randomFloat(2, 40, 65),
            'protein_pct' => fake()->randomFloat(2, 12, 22),
            'muscle_mass_g' => fake()->numberBetween(30_000, 60_000),
            'fat_free_mass_g' => fake()->numberBetween(40_000, 70_000),
            'ffmi' => fake()->randomFloat(1, 15, 24),
            'ffmi_normalized' => fake()->randomFloat(1, 15, 24),
            'bone_mass_g' => fake()->numberBetween(2_000, 4_000),
            'bmr_kcal' => fake()->numberBetween(1_200, 2_200),
            'metabolic_age' => fake()->numberBetween(18, 75),
            'bmi' => fake()->randomFloat(1, 18, 35),
            'ideal_weight_g' => fake()->numberBetween(55_000, 90_000),
            'body_type' => fake()->randomElement(['balanced', 'muscular', 'thick_set', 'overweight']),
            'body_score' => fake()->numberBetween(40, 95),
        ];
    }
}
