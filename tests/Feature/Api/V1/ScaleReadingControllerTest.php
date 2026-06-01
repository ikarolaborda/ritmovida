<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ScaleReadingControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function unauthenticated_requests_are_rejected(): void
    {
        $this->postJson('/api/v1/scale-readings', [])->assertUnauthorized();
        $this->getJson('/api/v1/scale-readings')->assertUnauthorized();
    }

    #[Test]
    public function it_stores_a_reading_decoded_from_raw_hex(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['scale-readings:write']);

        $hex = bin2hex(pack('C13', 0x00, 0x22, 0xEA, 0x07, 0x05, 0x18, 0x0A, 0x1E, 0x00, 0xF4, 0x01, 0x98, 0x3A));

        $response = $this->postJson('/api/v1/scale-readings', [
            'raw_hex' => $hex,
            'source' => 'sidecar',
            'device_address' => 'AA:BB:CC:DD:EE:FF',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.weight_kg', 75)
            ->assertJsonPath('data.impedance_ohm', 500)
            ->assertJsonPath('data.source', 'sidecar');

        $this->assertDatabaseCount('scale_readings', 1);
        $this->assertDatabaseHas('scale_readings', [
            'user_id' => $user->id,
            'weight_g' => 75_000,
            'impedance_ohm' => 500,
        ]);
        $this->assertDatabaseHas('body_compositions', [
            'user_id' => $user->id,
        ]);
    }

    #[Test]
    public function it_accepts_the_app_source_from_the_native_bluetooth_client(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['scale-readings:write']);

        $hex = bin2hex(pack('C13', 0x00, 0x22, 0xEA, 0x07, 0x05, 0x18, 0x0A, 0x1E, 0x00, 0xF4, 0x01, 0x98, 0x3A));

        $this->postJson('/api/v1/scale-readings', [
            'raw_hex' => $hex,
            'source' => 'app',
        ])
            ->assertCreated()
            ->assertJsonPath('data.source', 'app');

        $this->assertDatabaseHas('scale_readings', [
            'user_id' => $user->id,
            'source' => 'app',
        ]);
    }

    #[Test]
    public function it_stores_a_reading_from_explicit_fields(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/scale-readings', [
            'weight_g' => 70_000,
            'impedance_ohm' => 450,
            'measured_at' => '2026-05-24T08:00:00Z',
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('scale_readings', 1);
    }

    #[Test]
    public function it_is_idempotent_on_repeat_payloads(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $payload = [
            'weight_g' => 72_000,
            'measured_at' => '2026-05-24T08:00:00Z',
        ];

        $first = $this->postJson('/api/v1/scale-readings', $payload);
        $first->assertCreated();

        $second = $this->postJson('/api/v1/scale-readings', $payload);
        $second->assertOk();

        $this->assertDatabaseCount('scale_readings', 1);
    }

    #[Test]
    public function it_validates_required_payload_shape(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/scale-readings', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['raw_hex', 'weight_g']);
    }

    #[Test]
    public function it_rejects_malformed_hex(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/scale-readings', ['raw_hex' => 'not-hex'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['raw_hex']);
    }

    #[Test]
    public function index_returns_only_the_authenticated_users_readings(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        ScaleReading::factory()->count(2)->create(['user_id' => $user->id]);
        ScaleReading::factory()->count(3)->create(['user_id' => $other->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/scale-readings')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function index_returns_only_readings_changed_after_the_since_cursor(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $readings = ScaleReading::factory()->count(2)->create(['user_id' => $user->id]);

        ScaleReading::query()->whereKey($readings[0]->id)->update(['updated_at' => now()->subDays(2)]);
        ScaleReading::query()->whereKey($readings[1]->id)->update(['updated_at' => now()->subMinutes(5)]);

        $cursor = now()->subDay()->toIso8601String();

        $this->getJson('/api/v1/scale-readings?since='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $readings[1]->id)
            ->assertJsonPath('data.0.updated_at', fn (?string $value): bool => $value !== null);
    }
}
