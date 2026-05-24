<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Health;

use App\Enums\ActivityLevelEnum;
use App\Enums\SexEnum;
use App\Models\Profile;
use App\Services\Health\BodyCompositionCalculator;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BodyCompositionCalculator::class)]
final class BodyCompositionCalculatorTest extends TestCase
{
    private BodyCompositionCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new BodyCompositionCalculator;
    }

    #[Test]
    public function it_returns_only_bmi_when_profile_is_missing(): void
    {
        $result = $this->calculator->estimate(weightGrams: 80_000, impedanceOhm: 500, profile: null);

        $this->assertNull($result['bmi']);
        $this->assertNull($result['bmr_kcal']);
        $this->assertNull($result['body_fat_pct']);
        $this->assertNull($result['water_pct']);
    }

    #[Test]
    public function it_computes_bmi_bmr_and_body_fat_with_impedance(): void
    {
        Carbon::setTestNow('2026-05-24');
        $profile = $this->profile(SexEnum::Male, dob: '1990-01-01', heightCm: 180);

        $result = $this->calculator->estimate(weightGrams: 80_000, impedanceOhm: 500, profile: $profile);

        // BMI = 80 / (1.80^2) = 24.69
        $this->assertEquals(24.7, $result['bmi']);
        // BMR Mifflin-St Jeor (male): 10*80 + 6.25*180 - 5*36 + 5 = 800 + 1125 - 180 + 5 = 1750
        $this->assertSame(1_750, $result['bmr_kcal']);
        $this->assertNotNull($result['body_fat_pct']);
        $this->assertGreaterThan(10.0, $result['body_fat_pct']);
        $this->assertLessThan(40.0, $result['body_fat_pct']);
        $this->assertNotNull($result['water_pct']);
        $this->assertNotNull($result['muscle_mass_g']);
        $this->assertNotNull($result['bone_mass_g']);
        $this->assertNotNull($result['visceral_fat']);
        $this->assertNotNull($result['metabolic_age']);
    }

    #[Test]
    public function it_falls_back_to_bmi_based_body_fat_when_impedance_is_missing(): void
    {
        Carbon::setTestNow('2026-05-24');
        $profile = $this->profile(SexEnum::Female, dob: '1990-01-01', heightCm: 165);

        $result = $this->calculator->estimate(weightGrams: 65_000, impedanceOhm: null, profile: $profile);

        $this->assertNotNull($result['body_fat_pct']);
        $this->assertNotNull($result['water_pct']);
    }

    #[Test]
    public function it_clamps_body_fat_within_a_physiologic_range(): void
    {
        Carbon::setTestNow('2026-05-24');
        $profile = $this->profile(SexEnum::Male, dob: '1990-01-01', heightCm: 180);

        $result = $this->calculator->estimate(weightGrams: 30_000, impedanceOhm: 200, profile: $profile);

        $this->assertGreaterThanOrEqual(3.0, $result['body_fat_pct']);
        $this->assertLessThanOrEqual(70.0, $result['body_fat_pct']);
    }

    private function profile(SexEnum $sex, string $dob, int $heightCm): Profile
    {
        $profile = new Profile;
        $profile->sex = $sex;
        $profile->dob = Carbon::parse($dob);
        $profile->height_cm = $heightCm;
        $profile->activity_level = ActivityLevelEnum::Moderate;

        return $profile;
    }
}
