<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Actions\Scale\RecalculateBodyComposition;
use App\Models\Profile;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ScaleReadingShowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_requires_authentication(): void
    {
        $reading = ScaleReading::factory()->create();

        $this->getJson('/api/v1/scale-readings/'.$reading->id)->assertUnauthorized();
    }

    #[Test]
    public function the_owner_can_view_a_reading(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($user)->create();

        $this->getJson('/api/v1/scale-readings/'.$reading->id)
            ->assertOk()
            ->assertJsonPath('data.id', $reading->id);
    }

    #[Test]
    public function a_non_owner_gets_not_found(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($other)->create();

        $this->getJson('/api/v1/scale-readings/'.$reading->id)->assertNotFound();
    }

    #[Test]
    public function it_serializes_body_composition_decimals_as_numbers(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'sex' => 'male',
            'dob' => '1990-01-01',
            'height_cm' => 180,
        ]);
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 95_000,
            'impedance_ohm' => 520,
        ]);
        app(RecalculateBodyComposition::class)->forReading($reading->fresh(), $user->profile);

        $bmi = $this->getJson('/api/v1/scale-readings/'.$reading->id)
            ->assertOk()
            ->json('data.body_composition.bmi');

        $this->assertNotNull($bmi);
        $this->assertIsFloat($bmi);
    }

    #[Test]
    public function it_exposes_the_full_body_composition_detail_with_gauges(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'sex' => 'male',
            'dob' => '1990-01-01',
            'height_cm' => 180,
        ]);
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 95_000,
            'impedance_ohm' => 520,
        ]);
        app(RecalculateBodyComposition::class)->forReading($reading->fresh(), $user->profile);

        $bc = $this->getJson('/api/v1/scale-readings/'.$reading->id)
            ->assertOk()
            ->json('data.body_composition');

        foreach (['protein_pct', 'body_score', 'ideal_weight_g', 'body_type', 'body_type_label', 'gauges', 'fat_free_mass_g', 'ffmi', 'ffmi_normalized', 'target_weight_range'] as $key) {
            $this->assertArrayHasKey($key, $bc);
        }

        $this->assertNotEmpty($bc['gauges']);

        $bmiGauge = collect($bc['gauges'])->firstWhere('key', 'bmi');
        $this->assertNotNull($bmiGauge);
        $this->assertIsFloat($bmiGauge['value']);
        $this->assertNotEmpty($bmiGauge['bands']);
        $this->assertArrayHasKey('color', $bmiGauge['bands'][0]);
        $this->assertContains($bmiGauge['status'], ['low', 'normal', 'increased', 'high']);
    }

    #[Test]
    public function it_exposes_lean_mass_metrics_and_a_target_weight_range(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'sex' => 'male',
            'dob' => '1990-01-01',
            'height_cm' => 180,
        ]);
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 95_000,
            'impedance_ohm' => 520,
        ]);
        app(RecalculateBodyComposition::class)->forReading($reading->fresh(), $user->profile);

        $bc = $this->getJson('/api/v1/scale-readings/'.$reading->id)
            ->assertOk()
            ->json('data.body_composition');

        $this->assertIsInt($bc['fat_free_mass_g']);
        $this->assertIsFloat($bc['ffmi']);
        $this->assertIsFloat($bc['ffmi_normalized']);

        $range = $bc['target_weight_range'];
        $this->assertSame(14.0, (float) $range['body_fat_pct_min']);
        $this->assertSame(17.0, (float) $range['body_fat_pct_max']);
        $this->assertLessThan($range['max_g'], $range['min_g']);

        // The target range keeps the measured fat-free mass at the band's edges.
        $this->assertEqualsWithDelta($bc['fat_free_mass_g'] / 0.86, $range['min_g'], 100);
        $this->assertEqualsWithDelta($bc['fat_free_mass_g'] / 0.83, $range['max_g'], 100);

        $ffmiGauge = collect($bc['gauges'])->firstWhere('key', 'ffmi_normalized');
        $this->assertNotNull($ffmiGauge);
        $this->assertContains($ffmiGauge['status'], ['low', 'normal', 'great', 'high']);
    }
}
