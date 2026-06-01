<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubscriptionStatusEnum;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'original_transaction_id' => (string) $this->faker->unique()->numerify('20000#########'),
            'product_id' => 'aerolambda.tech.heartbeatapp.pro.monthly',
            'status' => SubscriptionStatusEnum::Active,
            'app_account_token' => (string) Str::uuid(),
            'environment' => 'Sandbox',
            'current_period_end' => now()->addMonth(),
            'revoked_at' => null,
            'auto_renew_status' => true,
            'last_transaction_id' => (string) $this->faker->unique()->numerify('20000#########'),
            'last_signed_at' => now(),
            'raw_payload' => [],
        ];
    }

    public function expired(): self
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionStatusEnum::Expired,
            'current_period_end' => now()->subDay(),
        ]);
    }

    public function inGrace(): self
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionStatusEnum::InGrace,
            'current_period_end' => now()->subDay(),
        ]);
    }
}
