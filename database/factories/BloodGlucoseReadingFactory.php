<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GlucoseMeasurementContextEnum;
use App\Enums\GlucosePeriodEnum;
use App\Models\BloodGlucoseReading;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BloodGlucoseReading>
 */
class BloodGlucoseReadingFactory extends Factory
{
    protected $model = BloodGlucoseReading::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'measured_at' => now(),
            'recorded_date' => today(),
            'period' => fake()->randomElement(GlucosePeriodEnum::cases())->value,
            'measurement_context' => fake()->randomElement(GlucoseMeasurementContextEnum::cases())->value,
            'value_mg_dl' => fake()->numberBetween(70, 180),
            'source' => 'manual',
            'notes' => null,
        ];
    }

    public function morning(): static
    {
        return $this->state(fn (): array => [
            'period' => GlucosePeriodEnum::Morning->value,
            'measurement_context' => GlucoseMeasurementContextEnum::Fasting->value,
        ]);
    }

    public function evening(): static
    {
        return $this->state(fn (): array => [
            'period' => GlucosePeriodEnum::Evening->value,
            'measurement_context' => GlucoseMeasurementContextEnum::Bedtime->value,
        ]);
    }
}
