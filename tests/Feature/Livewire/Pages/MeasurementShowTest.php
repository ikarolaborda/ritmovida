<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\BodyComposition;
use App\Models\Goal;
use App\Models\Profile;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MeasurementShowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_body_score_and_gauges_for_the_owner(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create(['sex' => 'male']);
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 80_000]);
        $composition = BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'body_score' => 72,
            'bmi' => 24.5,
        ]);

        $this->actingAs($user);

        Volt::test('pages.measurements.show', ['reading' => $reading])
            ->assertOk()
            ->assertSee('72')
            ->assertSee((string) $composition->bmi);
    }

    #[Test]
    public function it_labels_the_bmi_reference_weight_and_hides_the_target_range_without_a_recomposition_goal(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create(['sex' => 'male']);
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 91_200]);
        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'fat_free_mass_g' => 64_500,
        ]);

        $this->actingAs($user);

        Volt::test('pages.measurements.show', ['reading' => $reading])
            ->assertOk()
            ->assertSee(__('Reference weight (BMI 22)'))
            ->assertDontSee(__('Ideal weight'))
            ->assertDontSee(__('Target weight range'));
    }

    #[Test]
    public function it_shows_the_lean_preserving_target_range_with_an_active_recomposition_goal(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create(['sex' => 'male']);
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 91_200]);
        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'fat_free_mass_g' => 64_500,
        ]);
        Goal::factory()->for($user)->create([
            'type' => 'muscle_mass',
            'target_value' => 58,
            'status' => 'active',
        ]);

        $this->actingAs($user);

        // FFM 64.5 kg at the male 14–17% band → 75.0–77.7 kg.
        Volt::test('pages.measurements.show', ['reading' => $reading])
            ->assertOk()
            ->assertSee(__('Target weight range'))
            ->assertSee('75.0–77.7');
    }

    #[Test]
    public function it_nudges_when_metrics_are_not_derivable(): void
    {
        $user = User::factory()->create();
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 80_000]);
        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'bmi' => null,
            'body_fat_pct' => null,
            'body_score' => null,
        ]);

        $this->actingAs($user);

        Volt::test('pages.measurements.show', ['reading' => $reading])
            ->assertOk()
            ->assertSee(route('profile.edit'));
    }

    #[Test]
    public function it_forbids_viewing_another_users_reading(): void
    {
        $owner = User::factory()->create();
        $reading = ScaleReading::factory()->for($owner)->create();

        $this->actingAs(User::factory()->create());

        Volt::test('pages.measurements.show', ['reading' => $reading])
            ->assertForbidden();
    }
}
