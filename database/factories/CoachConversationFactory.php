<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CoachConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoachConversation>
 */
class CoachConversationFactory extends Factory
{
    protected $model = CoachConversation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
        ];
    }
}
