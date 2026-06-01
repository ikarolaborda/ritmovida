<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SubscriptionEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionEvent>
 */
class SubscriptionEventFactory extends Factory
{
    protected $model = SubscriptionEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'notification_uuid' => (string) Str::uuid(),
            'type' => 'DID_RENEW',
            'subtype' => null,
            'original_transaction_id' => (string) $this->faker->numerify('20000#########'),
            'signed_payload' => 'ey.signed.payload',
            'signed_at' => now(),
            'processed_at' => now(),
            'processing_error' => null,
        ];
    }
}
