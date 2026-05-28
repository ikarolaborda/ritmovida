<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class WorkoutSuggestControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_suggest_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/workouts/suggest', ['focus' => 'fat loss'])->assertUnauthorized();
    }

    #[Test]
    public function it_suggests_exercises_and_resolves_them_to_the_catalog(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        $running = Exercise::factory()->create(['name' => 'Running', 'category' => 'cardio']);

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['exercise_name' => 'Running', 'category' => 'cardio', 'duration_min' => 20, 'reps' => 0, 'rationale' => 'Burns calories.'],
                ],
            ]),
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/workouts/suggest', ['focus' => '20 minutes fat loss'])
            ->assertOk()
            ->assertJsonPath('data.ai_available', true)
            ->assertJsonPath('data.items.0.exercise_id', $running->id)
            ->assertJsonPath('data.items.0.name', 'Running');
    }

    #[Test]
    public function it_returns_an_empty_suggestion_when_no_ai_key_is_configured(): void
    {
        config(['prism.providers.openai.api_key' => null]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/workouts/suggest', ['focus' => 'fat loss'])
            ->assertOk()
            ->assertJsonPath('data.ai_available', false)
            ->assertJsonCount(0, 'data.items');
    }

    #[Test]
    public function it_requires_a_focus(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/workouts/suggest', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('focus');
    }
}
