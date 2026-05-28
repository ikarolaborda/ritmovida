<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MeasurementControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_measurements_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/measurements', [])->assertUnauthorized();
    }

    #[Test]
    public function it_rejects_a_token_without_the_measurements_write_ability(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['profile:read']);

        $this->postJson('/api/v1/measurements', [
            'external_uuid' => (string) Str::uuid(),
            'measured_at' => '2026-05-20T08:00:00Z',
            'weight_g' => 80_000,
        ])->assertForbidden();
    }

    #[Test]
    public function it_ingests_a_healthkit_measurement_and_derives_body_composition(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $uuid = (string) Str::uuid();

        $this->postJson('/api/v1/measurements', [
            'external_uuid' => $uuid,
            'measured_at' => '2026-05-20T08:00:00Z',
            'weight_g' => 80_000,
        ])
            ->assertCreated()
            ->assertJsonPath('data.external_uuid', $uuid)
            ->assertJsonPath('data.source', 'healthkit')
            ->assertJsonPath('data.authoritative', false)
            ->assertJsonPath('data.weight_kg', 80);

        $reading = ScaleReading::query()->where('external_uuid', $uuid)->first();
        $this->assertNotNull($reading);
        $this->assertDatabaseHas('body_compositions', ['scale_reading_id' => $reading->id]);
    }

    #[Test]
    public function it_replays_a_measurement_with_the_same_external_uuid_without_duplicating(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $payload = [
            'external_uuid' => (string) Str::uuid(),
            'measured_at' => '2026-05-20T08:00:00Z',
            'weight_g' => 80_000,
        ];

        $created = $this->postJson('/api/v1/measurements', $payload)->assertCreated();
        $id = $created->json('data.id');

        $this->postJson('/api/v1/measurements', $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->assertSame(1, ScaleReading::query()->where('external_uuid', $payload['external_uuid'])->count());
    }

    #[Test]
    public function it_returns_409_when_an_external_sample_collides_with_an_existing_reading(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        // A raw reading already occupies this (measured_at, weight_g) slot.
        ScaleReading::factory()->create([
            'user_id' => $user->id,
            'measured_at' => '2026-05-20T08:00:00Z',
            'weight_g' => 80_000,
            'source' => 'sidecar',
        ]);

        $this->postJson('/api/v1/measurements', [
            'external_uuid' => (string) Str::uuid(),
            'measured_at' => '2026-05-20T08:00:00Z',
            'weight_g' => 80_000,
        ])
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    #[Test]
    public function it_validates_the_measurement_payload(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $this->postJson('/api/v1/measurements', ['weight_g' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['external_uuid', 'measured_at', 'weight_g']);
    }
}
