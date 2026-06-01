<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CoachMemoryKindEnum;
use App\Models\CoachMemory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoachMemory>
 */
class CoachMemoryFactory extends Factory
{
    protected $model = CoachMemory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $content = $this->faker->unique()->sentence();

        return [
            'user_id' => User::factory(),
            'kind' => CoachMemoryKindEnum::Fact,
            'content' => $content,
            'content_hash' => hash('sha256', mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $content)))),
            'salience' => 3,
            'source' => 'coach',
            'is_active' => true,
            'recall_count' => 0,
        ];
    }

    public function kind(CoachMemoryKindEnum $kind): self
    {
        return $this->state(fn (): array => ['kind' => $kind]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
