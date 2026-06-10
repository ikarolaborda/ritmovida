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

    #[Test]
    public function it_derives_protein_ideal_weight_body_type_and_score_with_a_profile(): void
    {
        Carbon::setTestNow('2026-05-24');
        $profile = $this->profile(SexEnum::Male, dob: '1990-01-01', heightCm: 180);

        $result = $this->calculator->estimate(weightGrams: 80_000, impedanceOhm: 500, profile: $profile);

        $this->assertNotNull($result['protein_pct']);
        $this->assertGreaterThan(5.0, $result['protein_pct']);
        // Ideal weight at BMI 22 for 1.80 m = 22 * 3.24 = 71.28 kg.
        $this->assertSame(71_280, $result['ideal_weight_g']);
        $this->assertNotNull($result['body_type']);
        $this->assertIsInt($result['body_score']);
        $this->assertGreaterThanOrEqual(0, $result['body_score']);
        $this->assertLessThanOrEqual(100, $result['body_score']);
    }

    #[Test]
    public function it_derives_fat_free_mass_and_ffmi_with_a_profile(): void
    {
        Carbon::setTestNow('2026-05-24');
        $profile = $this->profile(SexEnum::Male, dob: '1990-01-01', heightCm: 180);

        $result = $this->calculator->estimate(weightGrams: 80_000, impedanceOhm: 500, profile: $profile);

        $expectedFfmG = (int) round(80_000 * (100.0 - $result['body_fat_pct']) / 100.0);
        $this->assertSame($expectedFfmG, $result['fat_free_mass_g']);

        $expectedFfmi = round(($expectedFfmG / 1000.0) / (1.8 * 1.8), 1);
        $this->assertSame($expectedFfmi, $result['ffmi']);

        // At exactly 1.80 m the Kouri height correction is zero.
        $this->assertSame($expectedFfmi, $result['ffmi_normalized']);
    }

    #[Test]
    public function it_normalizes_ffmi_for_shorter_statures(): void
    {
        Carbon::setTestNow('2026-05-24');
        $profile = $this->profile(SexEnum::Male, dob: '1990-01-01', heightCm: 170);

        $result = $this->calculator->estimate(weightGrams: 80_000, impedanceOhm: 500, profile: $profile);

        $ffmKg = $result['fat_free_mass_g'] / 1000.0;
        $rawFfmi = $ffmKg / (1.7 * 1.7);

        $this->assertSame(round($rawFfmi + 6.3 * (1.8 - 1.7), 1), $result['ffmi_normalized']);
        $this->assertGreaterThan($result['ffmi'], $result['ffmi_normalized']);
    }

    #[Test]
    public function it_leaves_derived_metrics_null_without_a_profile(): void
    {
        $result = $this->calculator->estimate(weightGrams: 80_000, impedanceOhm: 500, profile: null);

        $this->assertNull($result['protein_pct']);
        $this->assertNull($result['ideal_weight_g']);
        $this->assertNull($result['body_type']);
        $this->assertNull($result['body_score']);
        $this->assertNull($result['fat_free_mass_g']);
        $this->assertNull($result['ffmi']);
        $this->assertNull($result['ffmi_normalized']);
    }

    #[Test]
    public function it_returns_all_null_for_a_zero_weight_reading(): void
    {
        $profile = $this->profile(SexEnum::Male, dob: '1990-01-01', heightCm: 180);

        $result = $this->calculator->estimate(weightGrams: 0, impedanceOhm: 500, profile: $profile);

        foreach ($result as $value) {
            $this->assertNull($value);
        }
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
