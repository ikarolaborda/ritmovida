<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WorkoutHealthKitImportTest extends TestCase
{
    use RefreshDatabase;

    private function body(Exercise $exercise, array $overrides = []): array
    {
        return array_merge([
            'client_generated_uuid' => (string) Str::uuid(),
            'started_at' => now()->toIso8601String(),
            'source' => 'healthkit',
            'active_energy_kcal' => 150,
            'sets' => [
                ['exercise_id' => $exercise->id, 'minutes' => 45.0, 'reps' => null, 'weight_kg' => null],
            ],
        ], $overrides);
    }

    #[Test]
    public function it_imports_a_healthkit_strength_workout_with_active_energy(): void
    {
        $exercise = Exercise::factory()->create(['name' => 'Push-ups', 'category' => 'strength', 'met' => 8.0]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/workouts', $this->body($exercise))->assertCreated();
    }

    #[Test]
    public function it_imports_a_healthkit_strength_workout_without_active_energy(): void
    {
        $exercise = Exercise::factory()->create(['name' => 'Push-ups', 'category' => 'strength', 'met' => 8.0]);
        Sanctum::actingAs(User::factory()->create());

        $body = $this->body($exercise);
        unset($body['active_energy_kcal']);

        $this->postJson('/api/v1/workouts', $body)->assertCreated();
    }

    #[Test]
    public function it_imports_a_healthkit_strength_workout_with_a_minutes_only_set(): void
    {
        $exercise = Exercise::factory()->create(['name' => 'Push-ups', 'category' => 'strength', 'met' => 8.0]);
        Sanctum::actingAs(User::factory()->create());

        $body = $this->body($exercise, [
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => null, 'reps' => null, 'weight_kg' => null]],
        ]);
        unset($body['active_energy_kcal']);

        $this->postJson('/api/v1/workouts', $body)->assertCreated();
    }
}
