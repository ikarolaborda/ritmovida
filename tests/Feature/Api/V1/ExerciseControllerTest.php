<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ExerciseControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_exercises_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/exercises')->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_exercise_catalog(): void
    {
        Exercise::factory()->create(['name' => 'Bench press', 'category' => 'strength']);
        Exercise::factory()->create(['name' => 'Running', 'category' => 'cardio']);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/exercises')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Bench press')
            ->assertJsonPath('data.0.category', 'strength');
    }
}
