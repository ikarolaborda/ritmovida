<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\BloodGlucoseReading;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BloodGlucoseReadingControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/blood-glucose-readings')->assertUnauthorized();
        $this->postJson('/api/v1/blood-glucose-readings', [])->assertUnauthorized();
    }

    #[Test]
    public function a_user_must_enable_diabetes_tracking_before_logging_a_reading(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('profile');
    }

    #[Test]
    public function it_stores_morning_and_evening_readings_and_normalizes_units(): void
    {
        $user = $this->actAsDiabeticUser('type_1');

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.period', 'morning')
            ->assertJsonPath('data.measurement_context', 'fasting')
            ->assertJsonPath('data.value_mg_dl', 108)
            ->assertJsonPath('data.value_mmol_l', 6);

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload([
            'measured_at' => '2026-07-18T21:15:00+01:00',
            'period' => 'evening',
            'measurement_context' => 'bedtime',
            'value' => 5.5,
            'unit' => 'mmol/L',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.value_mg_dl', 99)
            ->assertJsonPath('data.value_mmol_l', 5.5);

        $this->assertDatabaseCount('blood_glucose_readings', 2);
        $this->assertDatabaseHas('blood_glucose_readings', [
            'user_id' => $user->id,
            'period' => 'evening',
            'value_mg_dl' => 99,
        ]);
        $this->assertSame(
            '2026-07-18',
            BloodGlucoseReading::query()->where('period', 'evening')->firstOrFail()->recorded_date->toDateString(),
        );
    }

    #[Test]
    public function a_second_entry_for_the_same_local_day_and_period_updates_the_slot(): void
    {
        $this->actAsDiabeticUser();

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload())->assertCreated();
        $this->postJson('/api/v1/blood-glucose-readings', $this->payload(['value' => 121]))
            ->assertOk()
            ->assertJsonPath('data.value_mg_dl', 121);

        $this->assertDatabaseCount('blood_glucose_readings', 1);
    }

    #[Test]
    public function it_flags_low_readings_without_assigning_generic_high_targets(): void
    {
        $this->actAsDiabeticUser();

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload(['value' => 65]))
            ->assertCreated()
            ->assertJsonPath('data.safety_level', 'low');

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload([
            'measured_at' => '2026-07-18T20:00:00+01:00',
            'period' => 'evening',
            'value' => 250,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.safety_level', null);
    }

    #[Test]
    public function it_validates_the_value_against_the_selected_unit(): void
    {
        $this->actAsDiabeticUser();

        $this->postJson('/api/v1/blood-glucose-readings', $this->payload([
            'value' => 60,
            'unit' => 'mmol/L',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('value');
    }

    #[Test]
    public function the_index_is_bounded_filterable_and_scoped_to_the_user(): void
    {
        $user = $this->actAsDiabeticUser('type_2');
        $other = User::factory()->create();

        BloodGlucoseReading::factory()->for($user)->morning()->create([
            'measured_at' => now()->subDay(),
            'recorded_date' => now()->subDay()->toDateString(),
        ]);
        BloodGlucoseReading::factory()->for($user)->evening()->create([
            'measured_at' => now()->subDays(2),
            'recorded_date' => now()->subDays(2)->toDateString(),
        ]);
        BloodGlucoseReading::factory()->for($user)->morning()->create([
            'measured_at' => now()->subDays(40),
            'recorded_date' => now()->subDays(40)->toDateString(),
        ]);
        BloodGlucoseReading::factory()->for($other)->morning()->create();

        $this->getJson('/api/v1/blood-glucose-readings?days=30&period=morning')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.period', 'morning');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'measured_at' => '2026-07-18T07:30:00+01:00',
            'period' => 'morning',
            'measurement_context' => 'fasting',
            'value' => 108,
            'unit' => 'mg/dL',
            ...$overrides,
        ];
    }

    private function actAsDiabeticUser(string $type = 'type_1'): User
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'is_diabetic' => true,
            'diabetes_type' => $type,
            'timezone' => 'Europe/Lisbon',
        ]);
        Sanctum::actingAs($user);

        return $user;
    }
}
