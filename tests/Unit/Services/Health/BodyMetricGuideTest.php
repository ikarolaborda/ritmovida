<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Health;

use App\Enums\SexEnum;
use App\Services\Health\BodyMetricGuide;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BodyMetricGuide::class)]
final class BodyMetricGuideTest extends TestCase
{
    #[Test]
    public function it_classifies_bmi_into_bands(): void
    {
        $this->assertSame('low', BodyMetricGuide::classify('bmi', 17.0, null));
        $this->assertSame('normal', BodyMetricGuide::classify('bmi', 22.0, null));
        $this->assertSame('increased', BodyMetricGuide::classify('bmi', 28.0, null));
        $this->assertSame('high', BodyMetricGuide::classify('bmi', 31.0, null));
    }

    #[Test]
    public function it_classifies_body_fat_by_sex(): void
    {
        // 25% is increased for a man but still normal for a woman.
        $this->assertSame('increased', BodyMetricGuide::classify('body_fat_pct', 25.0, SexEnum::Male));
        $this->assertSame('normal', BodyMetricGuide::classify('body_fat_pct', 25.0, SexEnum::Female));
    }

    #[Test]
    public function it_returns_null_status_for_null_value(): void
    {
        $this->assertNull(BodyMetricGuide::classify('bmi', null, null));
    }

    #[Test]
    public function it_classifies_normalized_ffmi_by_sex(): void
    {
        // 19.3 is normal for a man but already great for a woman.
        $this->assertSame('normal', BodyMetricGuide::classify('ffmi_normalized', 19.3, SexEnum::Male));
        $this->assertSame('great', BodyMetricGuide::classify('ffmi_normalized', 19.3, SexEnum::Female));

        // Above the natural ceiling flags as high, not "better".
        $this->assertSame('high', BodyMetricGuide::classify('ffmi_normalized', 25.5, SexEnum::Male));
    }

    #[Test]
    public function it_computes_a_lean_preserving_target_weight_range(): void
    {
        // FFM 64.5 kg, male band 14–17%: 64.5/0.86 ≈ 75.0 kg to 64.5/0.83 ≈ 77.7 kg.
        $range = BodyMetricGuide::targetWeightRangeGrams(64_500, SexEnum::Male);

        $this->assertSame(75_000, $range['min_g']);
        $this->assertSame(77_700, $range['max_g']);
        $this->assertSame(14.0, $range['body_fat_pct_min']);
        $this->assertSame(17.0, $range['body_fat_pct_max']);
        $this->assertLessThan($range['max_g'], $range['min_g']);
    }

    #[Test]
    public function it_returns_no_target_range_without_fat_free_mass_or_sex(): void
    {
        $this->assertNull(BodyMetricGuide::targetWeightRangeGrams(null, SexEnum::Male));
        $this->assertNull(BodyMetricGuide::targetWeightRangeGrams(0, SexEnum::Male));
        $this->assertNull(BodyMetricGuide::targetWeightRangeGrams(64_500, null));
    }

    #[Test]
    public function it_scores_a_healthy_profile_higher_than_an_unhealthy_one(): void
    {
        $healthy = BodyMetricGuide::bodyScore([
            'bmi' => 22.0,
            'body_fat_pct' => 18.0,
            'water_pct' => 60.0,
            'protein_pct' => 18.0,
            'visceral_fat' => 5.0,
        ], SexEnum::Male);

        $unhealthy = BodyMetricGuide::bodyScore([
            'bmi' => 31.0,
            'body_fat_pct' => 30.0,
            'water_pct' => 50.0,
            'protein_pct' => 14.0,
            'visceral_fat' => 16.0,
        ], SexEnum::Male);

        $this->assertSame(100, $healthy);
        $this->assertGreaterThan($unhealthy, $healthy);
        $this->assertLessThan(60, $unhealthy);
    }

    #[Test]
    public function it_returns_null_score_without_metrics(): void
    {
        $this->assertNull(BodyMetricGuide::bodyScore([], SexEnum::Male));
    }
}
