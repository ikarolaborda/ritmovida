<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\Profile;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MeasurementsIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_the_authenticated_users_recent_readings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        ScaleReading::factory()->for($user)->create([
            'weight_g' => 72_350,
            'measured_at' => now(),
        ]);

        Volt::test('pages.measurements.index')
            ->assertSuccessful()
            ->assertSee('72,35 kg');
    }

    #[Test]
    public function it_does_not_leak_readings_from_other_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user);

        ScaleReading::factory()->for($other)->create(['weight_g' => 88_880]);

        Volt::test('pages.measurements.index')
            ->assertSuccessful()
            ->assertSee('Assim que você registrar uma leitura')
            ->assertDontSee('88,88 kg');
    }

    #[Test]
    public function it_refreshes_when_a_reading_is_ingested(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $component = Volt::test('pages.measurements.index')
            ->assertDontSee('81,2 kg');

        ScaleReading::factory()->for($user)->create([
            'weight_g' => 81_200,
            'measured_at' => now(),
        ]);

        $component->dispatch('scale-reading-ingested', readingId: 1)
            ->assertSee('81,2 kg');
    }

    #[Test]
    public function a_diabetic_user_can_log_a_normalized_morning_glucose_reading(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'is_diabetic' => true,
            'diabetes_type' => 'type_2',
            'timezone' => 'Europe/Lisbon',
        ]);
        $this->actingAs($user);

        Volt::test('pages.measurements.index')
            ->assertSee(__('Morning and evening blood glucose'))
            ->set('glucose_value', 5.5)
            ->set('glucose_unit', 'mmol/L')
            ->set('glucose_period', 'morning')
            ->set('glucose_context', 'fasting')
            ->set('glucose_measured_at', '2026-07-18T07:30')
            ->call('logGlucose')
            ->assertHasNoErrors()
            ->assertSee('99 mg/dL');

        $this->assertDatabaseHas('blood_glucose_readings', [
            'user_id' => $user->id,
            'period' => 'morning',
            'measurement_context' => 'fasting',
            'value_mg_dl' => 99,
        ]);
    }

    #[Test]
    public function a_user_without_diabetes_sees_setup_instead_of_the_glucose_form(): void
    {
        $this->actingAs(User::factory()->create());

        Volt::test('pages.measurements.index')
            ->assertSee(__('Blood glucose tracking'))
            ->assertDontSee(__('Save reading'));
    }
}
