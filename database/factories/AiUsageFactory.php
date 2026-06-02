<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsage>
 */
class AiUsageFactory extends Factory
{
    protected $model = AiUsage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $feature = $this->faker->randomElement(AiFeatureEnum::cases());
        $usedAt = now();

        return [
            'user_id' => User::factory(),
            'feature' => $feature,
            'usage_period' => $usedAt->format('Y-m'),
            'used_at' => $usedAt,
            'request_fingerprint' => null,
        ];
    }

    public function feature(AiFeatureEnum $feature): self
    {
        return $this->state(fn (): array => ['feature' => $feature]);
    }
}
