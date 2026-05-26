<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MedicationCategoryEnum;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Medication>
 */
class MedicationFactory extends Factory
{
    protected $model = Medication::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->randomElement(['Levothyroxine', 'Metformin', 'Testosterone', 'Vitamin D3', 'Omeprazole']),
            'category' => fake()->randomElement(MedicationCategoryEnum::cases())->value,
            'dci' => fake()->optional()->word(),
            'dose' => fake()->randomElement(['25 mcg', '500 mg', '1000 IU', '40 mg']),
            'form' => fake()->randomElement(['tablet', 'capsule', 'injection', 'drops']),
            'posology' => fake()->randomElement(['1x/day', '2x/day', 'weekly']),
            'started_on' => now()->subDays(fake()->numberBetween(0, 365))->toDateString(),
            'ended_on' => null,
            'active' => true,
            'notes' => fake()->optional()->sentence(),
            'source' => 'manual',
        ];
    }

    public function hormonal(): self
    {
        return $this->state(fn (): array => ['category' => MedicationCategoryEnum::Hormonal->value]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
