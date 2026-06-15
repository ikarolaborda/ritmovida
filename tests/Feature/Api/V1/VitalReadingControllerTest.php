<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\TokenAbility;
use App\Models\User;
use App\Models\VitalReading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class VitalReadingControllerTest extends TestCase
{
    use RefreshDatabase;

    private function actAsWriter(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, [TokenAbility::MeasurementsWrite->value]);

        return $user;
    }

    #[Test]
    public function it_requires_authentication_to_store(): void
    {
        $this->postJson('/api/v1/vitals', [])->assertUnauthorized();
    }

    #[Test]
    public function it_stores_a_resting_heart_rate_sample_and_is_idempotent(): void
    {
        $this->actAsWriter();

        $payload = [
            'external_uuid' => 'hk-rhr-1',
            'measured_at' => now()->toIso8601String(),
            'kind' => 'resting_heart_rate',
            'primary_value' => 58,
            'source' => 'healthkit',
        ];

        $this->postJson('/api/v1/vitals', $payload)
            ->assertCreated()
            ->assertJsonPath('data.kind', 'resting_heart_rate')
            ->assertJsonPath('data.primary_value', 58)
            ->assertJsonPath('data.unit', 'bpm')
            ->assertJsonPath('data.authoritative', false);

        // Re-posting the same external_uuid updates in place (200), never duplicates.
        $this->postJson('/api/v1/vitals', $payload)->assertOk();

        $this->assertSame(1, VitalReading::query()->count());
    }

    #[Test]
    public function it_stores_blood_pressure_with_both_values(): void
    {
        $this->actAsWriter();

        $this->postJson('/api/v1/vitals', [
            'external_uuid' => 'hk-bp-1',
            'measured_at' => now()->toIso8601String(),
            'kind' => 'blood_pressure',
            'primary_value' => 122,
            'secondary_value' => 79,
            'source' => 'healthkit',
        ])
            ->assertCreated()
            ->assertJsonPath('data.primary_value', 122)
            ->assertJsonPath('data.secondary_value', 79)
            ->assertJsonPath('data.unit', 'mmHg');
    }

    #[Test]
    public function it_rejects_blood_pressure_without_a_diastolic_value(): void
    {
        $this->actAsWriter();

        $this->postJson('/api/v1/vitals', [
            'external_uuid' => 'hk-bp-2',
            'measured_at' => now()->toIso8601String(),
            'kind' => 'blood_pressure',
            'primary_value' => 130,
            'source' => 'healthkit',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('secondary_value');
    }

    #[Test]
    public function it_rejects_a_physiologically_impossible_value(): void
    {
        $this->actAsWriter();

        $this->postJson('/api/v1/vitals', [
            'external_uuid' => 'hk-rhr-bad',
            'measured_at' => now()->toIso8601String(),
            'kind' => 'resting_heart_rate',
            'primary_value' => 5,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('primary_value');
    }

    #[Test]
    public function a_daily_summary_repost_updates_the_same_row(): void
    {
        $this->actAsWriter();

        $base = [
            'external_uuid' => 'hr-summary:2026-06-15',
            'measured_at' => now()->toIso8601String(),
            'kind' => 'heart_rate_summary_daily',
            'source' => 'healthkit',
        ];

        $this->postJson('/api/v1/vitals', [...$base, 'primary_value' => 70, 'raw' => ['min' => 52, 'avg' => 70, 'max' => 120]])
            ->assertCreated();

        // Later in the day the average shifts; the same synthetic id updates the row.
        $this->postJson('/api/v1/vitals', [...$base, 'primary_value' => 74, 'raw' => ['min' => 52, 'avg' => 74, 'max' => 150]])
            ->assertOk()
            ->assertJsonPath('data.primary_value', 74);

        $this->assertSame(1, VitalReading::query()->count());
    }

    #[Test]
    public function the_store_requires_the_measurements_write_ability(): void
    {
        // A token WITHOUT the write ability must be rejected by the ability middleware.
        Sanctum::actingAs(User::factory()->create(), [TokenAbility::ProfileRead->value]);

        $this->postJson('/api/v1/vitals', [
            'external_uuid' => 'hk-rhr-x',
            'measured_at' => now()->toIso8601String(),
            'kind' => 'resting_heart_rate',
            'primary_value' => 60,
        ])->assertForbidden();
    }

    #[Test]
    public function the_index_is_bounded_by_kind_and_window(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        VitalReading::factory()->for($user)->bloodPressure()->create(['measured_at' => now()->subDay()]);
        VitalReading::factory()->for($user)->create(['measured_at' => now()->subDays(2)]);
        VitalReading::factory()->for($user)->create(['measured_at' => now()->subDays(400)]);

        $this->getJson('/api/v1/vitals?kind=blood_pressure&days=30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'blood_pressure');

        // The 400-day-old reading is outside the default 30-day window.
        $this->getJson('/api/v1/vitals')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function it_does_not_return_another_users_vitals(): void
    {
        $user = User::factory()->create();
        VitalReading::factory()->for(User::factory()->create())->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/vitals')->assertOk()->assertJsonCount(0, 'data');
    }
}
