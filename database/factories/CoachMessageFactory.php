<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CoachConversation;
use App\Models\CoachMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoachMessage>
 */
class CoachMessageFactory extends Factory
{
    protected $model = CoachMessage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'coach_conversation_id' => CoachConversation::factory(),
            'role' => fake()->randomElement(['user', 'assistant']),
            'content' => fake()->sentence(),
            'tool_calls' => null,
        ];
    }
}
