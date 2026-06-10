<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Enums\SexEnum;

/**
 * Single source of truth for body-metric reference bands, mirroring the ranges
 * the Mi/Zepp app shows for the Mi Body Composition Scale 2. Drives both the
 * composite body score and the gauge UI so thresholds never drift apart.
 *
 * Bands are ordered low→high. Each band is [status, from, to, color] where
 * `from`/`to` are inclusive-of-from, exclusive-of-to; open ends use null.
 * Not medical-grade — these are trend-tracking approximations.
 *
 * @phpstan-type Band array{0: string, 1: float|null, 2: float|null, 3: string}
 */
final class BodyMetricGuide
{
    public const STATUS_COLORS = [
        'low' => 'sky',
        'insufficient' => 'rose',
        'normal' => 'emerald',
        'optimal' => 'emerald',
        'great' => 'sky',
        'increased' => 'amber',
        'high' => 'rose',
    ];

    /**
     * Points each metric contributes to the 0–100 body score, keyed by status.
     */
    private const SCORE_WEIGHTS = [
        'bmi' => ['normal' => 25, 'increased' => 12, 'low' => 6, 'high' => 4],
        'body_fat_pct' => ['normal' => 25, 'low' => 16, 'increased' => 12, 'high' => 4, 'great' => 20],
        'water_pct' => ['great' => 15, 'normal' => 15, 'insufficient' => 5],
        'visceral_fat' => ['normal' => 20, 'increased' => 10, 'high' => 0],
        'protein_pct' => ['high' => 15, 'normal' => 15, 'low' => 6],
    ];

    /**
     * @return list<Band>
     */
    public static function bands(string $metric, ?SexEnum $sex): array
    {
        $female = $sex === SexEnum::Female;

        return match ($metric) {
            'bmi' => [
                ['low', null, 18.5, 'sky'],
                ['normal', 18.5, 25.0, 'emerald'],
                ['increased', 25.0, 30.0, 'amber'],
                ['high', 30.0, null, 'rose'],
            ],
            'body_fat_pct' => $female
                ? [
                    ['low', null, 14.0, 'sky'],
                    ['normal', 14.0, 30.0, 'emerald'],
                    ['increased', 30.0, 35.0, 'amber'],
                    ['high', 35.0, null, 'rose'],
                ]
                : [
                    ['low', null, 11.0, 'sky'],
                    ['normal', 11.0, 22.0, 'emerald'],
                    ['increased', 22.0, 27.0, 'amber'],
                    ['high', 27.0, null, 'rose'],
                ],
            'water_pct' => $female
                ? [
                    ['insufficient', null, 45.0, 'rose'],
                    ['normal', 45.0, 60.0, 'emerald'],
                    ['great', 60.0, null, 'sky'],
                ]
                : [
                    ['insufficient', null, 55.0, 'rose'],
                    ['normal', 55.0, 65.0, 'emerald'],
                    ['great', 65.0, null, 'sky'],
                ],
            'protein_pct' => [
                ['low', null, 16.0, 'rose'],
                ['normal', 16.0, 20.0, 'emerald'],
                ['high', 20.0, null, 'sky'],
            ],
            'visceral_fat' => [
                ['normal', null, 10.0, 'emerald'],
                ['increased', 10.0, 15.0, 'amber'],
                ['high', 15.0, null, 'rose'],
            ],
            // Normalized FFMI fitness references (Kouri et al. 1995): untrained
            // averages, trained range, and the ~25 natural ceiling for men.
            // These are fitness anchors, not health thresholds.
            'ffmi_normalized' => $female
                ? [
                    ['low', null, 14.0, 'sky'],
                    ['normal', 14.0, 16.0, 'emerald'],
                    ['great', 16.0, 20.0, 'sky'],
                    ['high', 20.0, null, 'amber'],
                ]
                : [
                    ['low', null, 18.0, 'sky'],
                    ['normal', 18.0, 20.0, 'emerald'],
                    ['great', 20.0, 25.0, 'sky'],
                    ['high', 25.0, null, 'amber'],
                ],
            default => [],
        };
    }

    /**
     * Display scale [min, max] for the gauge bar of a metric.
     *
     * @return array{0: float, 1: float}
     */
    public static function scale(string $metric): array
    {
        return match ($metric) {
            'bmi' => [15.0, 35.0],
            'body_fat_pct' => [5.0, 45.0],
            'water_pct' => [35.0, 75.0],
            'protein_pct' => [10.0, 26.0],
            'visceral_fat' => [1.0, 20.0],
            'ffmi_normalized' => [12.0, 28.0],
            default => [0.0, 100.0],
        };
    }

    public static function classify(string $metric, ?float $value, ?SexEnum $sex): ?string
    {
        if ($value === null) {
            return null;
        }

        foreach (self::bands($metric, $sex) as [$status, $from, $to]) {
            $aboveFrom = $from === null || $value >= $from;
            $belowTo = $to === null || $value < $to;

            if ($aboveFrom && $belowTo) {
                return $status;
            }
        }

        return null;
    }

    /**
     * Default target body-fat band (ACE "fitness" anchors) used for the
     * lean-preserving weight range: a band, not a single number, because the
     * underlying body-fat estimate is BIA-derived and noisy.
     *
     * @return array{0: float, 1: float}
     */
    public static function targetBodyFatBand(?SexEnum $sex): array
    {
        return match ($sex) {
            SexEnum::Female => [21.0, 24.0],
            SexEnum::Male => [14.0, 17.0],
            default => [18.0, 21.0],
        };
    }

    /**
     * Weight range that would keep the given fat-free mass while landing inside
     * the sex-default target body-fat band: weight = FFM / (1 − bf). Unlike the
     * height-only BMI-22 reference, this respects how much lean mass the user
     * actually carries — and rises if they gain muscle. Rounded to 100 g to
     * avoid implying precision the scale estimate cannot support.
     *
     * @return array{min_g: int, max_g: int, body_fat_pct_min: float, body_fat_pct_max: float}|null
     */
    public static function targetWeightRangeGrams(?int $fatFreeMassG, ?SexEnum $sex): ?array
    {
        if ($fatFreeMassG === null || $fatFreeMassG <= 0 || $sex === null) {
            return null;
        }

        [$bfMin, $bfMax] = self::targetBodyFatBand($sex);

        return [
            'min_g' => (int) (round($fatFreeMassG / (1 - $bfMin / 100.0) / 100) * 100),
            'max_g' => (int) (round($fatFreeMassG / (1 - $bfMax / 100.0) / 100) * 100),
            'body_fat_pct_min' => $bfMin,
            'body_fat_pct_max' => $bfMax,
        ];
    }

    /**
     * Composite 0–100 score from the banded metrics that are available.
     *
     * @param  array<string, float|null>  $values
     */
    public static function bodyScore(array $values, ?SexEnum $sex): ?int
    {
        $earned = 0;
        $possible = 0;

        foreach (self::SCORE_WEIGHTS as $metric => $statusPoints) {
            if (! array_key_exists($metric, $values) || $values[$metric] === null) {
                continue;
            }

            $status = self::classify($metric, $values[$metric], $sex);

            if ($status === null) {
                continue;
            }

            $possible += max($statusPoints);
            $earned += $statusPoints[$status] ?? 0;
        }

        if ($possible === 0) {
            return null;
        }

        return (int) round($earned / $possible * 100);
    }
}
