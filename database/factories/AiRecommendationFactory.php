<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiRecommendationKindEnum;
use App\Models\AiRecommendation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRecommendation>
 */
class AiRecommendationFactory extends Factory
{
    protected $model = AiRecommendation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => fake()->randomElement(AiRecommendationKindEnum::cases())->value,
            'title' => fake()->sentence(4),
            'body_md' => fake()->paragraphs(3, true),
            'generated_at' => now(),
            'prompt_snapshot' => ['system' => 'You are a health coach.', 'user_summary' => []],
            'tool_calls' => [],
            'sources' => [],
        ];
    }
}
