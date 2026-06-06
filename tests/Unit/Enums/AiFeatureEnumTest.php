<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\AiFeatureEnum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AiFeatureEnumTest extends TestCase
{
    #[Test]
    public function it_pools_meal_and_workout_estimates_together_but_isolates_the_coach(): void
    {
        $this->assertSame('estimations', AiFeatureEnum::MealEstimate->pool());
        $this->assertSame('estimations', AiFeatureEnum::WorkoutSuggest->pool());
        $this->assertSame('coach_messages', AiFeatureEnum::CoachMessage->pool());
        $this->assertSame('energy_insight', AiFeatureEnum::EnergyInsight->pool());

        $this->assertSame(
            [AiFeatureEnum::MealEstimate, AiFeatureEnum::WorkoutSuggest],
            AiFeatureEnum::MealEstimate->poolFeatures(),
        );
        $this->assertSame(
            [AiFeatureEnum::MealEstimate, AiFeatureEnum::WorkoutSuggest],
            AiFeatureEnum::WorkoutSuggest->poolFeatures(),
        );
        $this->assertSame([AiFeatureEnum::CoachMessage], AiFeatureEnum::CoachMessage->poolFeatures());
        $this->assertSame([AiFeatureEnum::EnergyInsight], AiFeatureEnum::EnergyInsight->poolFeatures());
    }

    #[Test]
    public function it_reads_the_free_limit_for_its_pool_from_config(): void
    {
        config([
            'heartbeat.subscriptions.free.estimations_limit' => 7,
            'heartbeat.subscriptions.free.coach_messages_limit' => 3,
            'heartbeat.subscriptions.free.energy_insight_limit' => 2,
        ]);

        $this->assertSame(7, AiFeatureEnum::MealEstimate->freeLimit());
        $this->assertSame(7, AiFeatureEnum::WorkoutSuggest->freeLimit());
        $this->assertSame(3, AiFeatureEnum::CoachMessage->freeLimit());
        $this->assertSame(2, AiFeatureEnum::EnergyInsight->freeLimit());
    }
}
