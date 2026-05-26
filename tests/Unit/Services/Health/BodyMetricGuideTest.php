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
