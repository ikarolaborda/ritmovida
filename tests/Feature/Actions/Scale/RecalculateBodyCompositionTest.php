<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scale;

use App\Actions\Scale\RecalculateBodyComposition;
use App\Models\BodyComposition;
use App\Models\Profile;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RecalculateBodyCompositionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_recomputes_existing_readings_when_a_profile_is_added(): void
    {
        $user = User::factory()->create();
        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 80_000,
            'impedance_ohm' => 500,
        ]);

        $action = app(RecalculateBodyComposition::class);

        // Without a profile, the metrics that depend on height/age/sex are blank.
        $this->assertSame(1, $action->forUser($user));

        $composition = BodyComposition::query()->where('scale_reading_id', $reading->id)->firstOrFail();
        $this->assertNull($composition->bmi);
        $this->assertNull($composition->body_fat_pct);

        Profile::factory()->for($user)->create([
            'height_cm' => 180,
            'sex' => 'male',
            'dob' => '1990-01-01',
        ]);

        $this->assertSame(1, $action->forUser($user->fresh()));

        $composition->refresh();
        $this->assertNotNull($composition->bmi);
        $this->assertNotNull($composition->body_fat_pct);
        $this->assertNotNull($composition->water_pct);
        $this->assertNotNull($composition->muscle_mass_g);
    }
}
