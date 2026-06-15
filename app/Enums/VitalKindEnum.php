<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The vital-sign sample kinds Ritmovida ingests from HealthKit.
 *
 * Heart rate is captured natively by Apple Watch; blood pressure is NOT (no
 * watch sensor) — it arrives in HealthKit from a paired cuff as a systolic +
 * diastolic pair. To avoid flooding the server with continuous beat-to-beat
 * samples, raw heart rate is summarised per day (min/avg/max in `raw`); only
 * resting heart rate is stored per-sample.
 */
enum VitalKindEnum: string
{
    case RestingHeartRate = 'resting_heart_rate';
    case BloodPressure = 'blood_pressure';
    case HeartRateDailySummary = 'heart_rate_summary_daily';

    public function unit(): string
    {
        return match ($this) {
            self::BloodPressure => 'mmHg',
            default => 'bpm',
        };
    }

    /**
     * Blood pressure is the only paired vital: it needs both a primary
     * (systolic) and a secondary (diastolic) value to be meaningful.
     */
    public function requiresSecondary(): bool
    {
        return $this === self::BloodPressure;
    }
}
