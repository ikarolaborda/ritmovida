<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ScaleSourceEnum;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScaleReading>
 */
class ScaleReadingFactory extends Factory
{
    protected $model = ScaleReading::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'measured_at' => fake()->dateTimeBetween('-30 days', 'now'),
            'weight_g' => fake()->numberBetween(50_000, 110_000),
            'impedance_ohm' => fake()->optional()->numberBetween(300, 900),
            'stabilized' => true,
            'source' => fake()->randomElement(ScaleSourceEnum::cases())->value,
            'device_address' => strtoupper(fake()->macAddress()),
            'raw_payload' => null,
        ];
    }

    public function fromWebBluetooth(): self
    {
        return $this->state(fn (): array => ['source' => ScaleSourceEnum::WebBluetooth->value]);
    }

    public function fromSidecar(): self
    {
        return $this->state(fn (): array => ['source' => ScaleSourceEnum::Sidecar->value]);
    }
}
