<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TherapyGuardianConsent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TherapyGuardianConsent>
 */
class TherapyGuardianConsentFactory extends Factory
{
    protected $model = TherapyGuardianConsent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'guardian_name' => fake()->name(),
            'guardian_contact' => fake()->safeEmail(),
            'notice_version' => '2026-08-09',
            'consented_at' => CarbonImmutable::now(),
        ];
    }

    public function revoked(): self
    {
        return $this->state(fn (): array => ['revoked_at' => CarbonImmutable::now()]);
    }
}
