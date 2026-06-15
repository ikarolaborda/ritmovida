<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VitalKindEnum;
use App\Models\User;
use App\Models\VitalReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VitalReading>
 */
class VitalReadingFactory extends Factory
{
    protected $model = VitalReading::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'measured_at' => fake()->dateTimeBetween('-30 days', 'now'),
            'kind' => VitalKindEnum::RestingHeartRate->value,
            'primary_value' => fake()->numberBetween(48, 80),
            'secondary_value' => null,
            'unit' => 'bpm',
            'source' => 'healthkit',
            'external_uuid' => fake()->uuid(),
            'raw' => null,
        ];
    }

    public function bloodPressure(): self
    {
        return $this->state(fn (): array => [
            'kind' => VitalKindEnum::BloodPressure->value,
            'primary_value' => fake()->numberBetween(105, 135),
            'secondary_value' => fake()->numberBetween(65, 90),
            'unit' => 'mmHg',
        ]);
    }

    public function dailyHeartRateSummary(): self
    {
        return $this->state(fn (): array => [
            'kind' => VitalKindEnum::HeartRateDailySummary->value,
            'primary_value' => fake()->numberBetween(60, 90),
            'unit' => 'bpm',
            'raw' => ['min' => 52, 'avg' => 72, 'max' => 141],
        ]);
    }
}
