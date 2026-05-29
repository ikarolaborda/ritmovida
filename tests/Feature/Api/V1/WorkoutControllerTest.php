<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WorkoutControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_workout_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/workouts')->assertUnauthorized();
        $this->postJson('/api/v1/workouts', [])->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_users_workouts_with_sets(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $workout = Workout::factory()->for($user)->create();
        $exercise = Exercise::factory()->create(['name' => 'Bench press']);
        WorkoutSet::factory()->create([
            'workout_id' => $workout->id,
            'exercise_id' => $exercise->id,
            'reps' => 10,
        ]);

        $this->getJson('/api/v1/workouts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $workout->id)
            ->assertJsonPath('data.0.sets.0.exercise', 'Bench press')
            ->assertJsonPath('data.0.sets.0.reps', 10);
    }

    #[Test]
    public function it_only_lists_the_authenticated_users_workouts(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        Workout::factory()->for($other)->create();

        $this->getJson('/api/v1/workouts')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_logs_a_workout_with_sets(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create();

        $this->postJson('/api/v1/workouts', [
            'perceived_exertion' => 7,
            'sets' => [
                ['exercise_id' => $exercise->id, 'minutes' => 30, 'reps' => 12, 'weight_kg' => 40],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.perceived_exertion', 7)
            ->assertJsonPath('data.sets.0.exercise', $exercise->name);

        $this->assertDatabaseHas('workouts', ['user_id' => $user->id, 'perceived_exertion' => 7]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $exercise->id, 'reps' => 12]);
    }

    #[Test]
    public function it_rejects_a_workout_with_an_unknown_exercise(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workouts', [
            'sets' => [['exercise_id' => 999999, 'minutes' => 10]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('sets.0.exercise_id');
    }

    #[Test]
    public function it_rejects_a_workout_with_no_sets(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workouts', ['sets' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('sets');
    }

    #[Test]
    public function it_replays_a_workout_with_the_same_client_uuid_without_duplicating(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create();
        $uuid = (string) Str::uuid();

        $payload = [
            'client_generated_uuid' => $uuid,
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 20]],
        ];

        $created = $this->postJson('/api/v1/workouts', $payload)
            ->assertCreated()
            ->assertJsonPath('data.client_generated_uuid', $uuid);

        $id = $created->json('data.id');

        // A replay (offline queue retry) returns the same row with 200, not a duplicate 201.
        $this->postJson('/api/v1/workouts', $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.client_generated_uuid', $uuid);

        $this->assertSame(1, Workout::query()->where('client_generated_uuid', $uuid)->count());
    }

    #[Test]
    public function it_stores_healthkit_measured_active_energy_and_skips_the_met_calculation(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create(['met' => 8.0]);

        $this->postJson('/api/v1/workouts', [
            'source' => 'healthkit',
            'active_energy_kcal' => 347,
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 30]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.source', 'healthkit')
            ->assertJsonPath('data.authoritative', false)
            ->assertJsonPath('data.calories_kcal', 347);

        // The device-measured energy is stored verbatim and bodyweight_g_used stays
        // null to mark it as measured rather than MET-derived.
        $this->assertDatabaseHas('workouts', [
            'user_id' => $user->id,
            'source' => 'healthkit',
            'calories_kcal' => 347,
            'bodyweight_g_used' => null,
        ]);
    }

    #[Test]
    public function it_serializes_a_legacy_null_source_workout_as_authoritative_manual(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // A pre-existing row whose source was never set (legacy/web/AI workout).
        Workout::factory()->for($user)->create(['source' => null]);

        $this->getJson('/api/v1/workouts')
            ->assertOk()
            ->assertJsonPath('data.0.source', null)
            ->assertJsonPath('data.0.authoritative', true);
    }

    #[Test]
    public function it_marks_manual_workouts_as_authoritative(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create();

        $this->postJson('/api/v1/workouts', [
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 20]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.source', null)
            ->assertJsonPath('data.authoritative', true);
    }

    #[Test]
    public function it_rejects_active_energy_on_a_non_healthkit_workout(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create();

        $this->postJson('/api/v1/workouts', [
            'active_energy_kcal' => 500,
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 20]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('active_energy_kcal');
    }

    #[Test]
    public function it_rejects_an_unknown_workout_source(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create();

        $this->postJson('/api/v1/workouts', [
            'source' => 'garmin',
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 20]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('source');
    }

    #[Test]
    public function it_does_not_overwrite_healthkit_calories_on_replay(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $exercise = Exercise::factory()->create();
        $uuid = (string) Str::uuid();

        $created = $this->postJson('/api/v1/workouts', [
            'client_generated_uuid' => $uuid,
            'source' => 'healthkit',
            'active_energy_kcal' => 412,
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 25]],
        ])->assertCreated()->assertJsonPath('data.calories_kcal', 412);

        $id = $created->json('data.id');

        // A replay carrying a different energy must return the original row untouched.
        $this->postJson('/api/v1/workouts', [
            'client_generated_uuid' => $uuid,
            'source' => 'healthkit',
            'active_energy_kcal' => 999,
            'sets' => [['exercise_id' => $exercise->id, 'minutes' => 25]],
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.calories_kcal', 412);

        $this->assertSame(1, Workout::query()->where('client_generated_uuid', $uuid)->count());
    }

    #[Test]
    public function it_returns_only_workouts_changed_after_the_since_cursor(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $stale = Workout::factory()->for($user)->create();
        $fresh = Workout::factory()->for($user)->create();

        Workout::query()->whereKey($stale->id)->update(['updated_at' => now()->subDays(2)]);
        Workout::query()->whereKey($fresh->id)->update(['updated_at' => now()->subMinutes(5)]);

        $cursor = now()->subDay()->toIso8601String();

        $this->getJson('/api/v1/workouts?since='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $fresh->id)
            ->assertJsonPath('data.0.updated_at', fn (?string $value): bool => $value !== null);
    }

    #[Test]
    public function it_rejects_an_invalid_since_cursor(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workouts?since=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('since');
    }
}
