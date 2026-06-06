<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The metered AI surfaces. Several features can share one monthly free-tier quota: meal and workout
 * estimates draw from a single "estimations" pool, while the coach has its own "coach_messages" pool.
 * Pool membership is the unit the quota counts and limits against — never the individual feature.
 */
enum AiFeatureEnum: string
{
    case MealEstimate = 'meal_estimate';
    case WorkoutSuggest = 'workout_suggest';
    case CoachMessage = 'coach_message';
    case EnergyInsight = 'energy_insight';

    /**
     * The quota pool this feature draws from. Features in the same pool share one monthly limit.
     */
    public function pool(): string
    {
        return match ($this) {
            self::MealEstimate, self::WorkoutSuggest => 'estimations',
            self::CoachMessage => 'coach_messages',
            self::EnergyInsight => 'energy_insight',
        };
    }

    /**
     * Every feature that shares this feature's pool — the set the period count spans.
     *
     * @return list<self>
     */
    public function poolFeatures(): array
    {
        return match ($this->pool()) {
            'estimations' => [self::MealEstimate, self::WorkoutSuggest],
            'energy_insight' => [self::EnergyInsight],
            default => [self::CoachMessage],
        };
    }

    /**
     * The free-tier monthly limit for this feature's pool, from config.
     */
    public function freeLimit(): int
    {
        return (int) config('heartbeat.subscriptions.free.'.$this->pool().'_limit');
    }

    /**
     * The paid fair-use monthly cap for this feature's pool, from config. Generous by design — it
     * bounds the abuse tail, not normal paid use.
     */
    public function paidLimit(): int
    {
        return (int) config('heartbeat.subscriptions.paid.'.$this->pool().'_limit');
    }
}
