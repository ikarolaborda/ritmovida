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

        foreach (['protein_pct', 'body_score', 'ideal_weight_g', 'body_type', 'body_type_label', 'gauges'] as $key) {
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
}
