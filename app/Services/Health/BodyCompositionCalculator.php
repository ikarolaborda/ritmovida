<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Enums\SexEnum;
use App\Models\Profile;

/**
 * Body-composition estimator inspired by the openScale Xiaomi MiScale 2 driver.
 *
 * The Mi BCS2 firmware itself derives these values from weight, impedance, age,
 * sex, and height. The formulas below are approximations of the equations
 * reverse-engineered by the openScale community (oliexdev/openScale). They are
 * close enough for trend tracking but should not be considered medical-grade.
 *
 * @phpstan-type BodyCompositionEstimate array{
 *     bmi: float|null,
 *     body_fat_pct: float|null,
 *     visceral_fat: float|null,
 *     water_pct: float|null,
 *     muscle_mass_g: int|null,
 *     bone_mass_g: int|null,
 *     bmr_kcal: int|null,
 *     metabolic_age: int|null,
 * }
 */
final class BodyCompositionCalculator
{
    /**
     * Estimate body composition for a single reading.
     *
     * @return BodyCompositionEstimate
     */
    public function estimate(
        int $weightGrams,
        ?int $impedanceOhm,
        ?Profile $profile,
    ): array {
        $weightKg = $weightGrams / 1000.0;
        $heightCm = $profile?->height_cm !== null ? (float) $profile->height_cm : null;
        $ageYears = $profile?->dob !== null ? (int) $profile->dob->diffInYears(now()) : null;
        $sex = $profile?->sex;

        $bmi = $this->bmi($weightKg, $heightCm);
        $bmr = $this->bmr($weightKg, $heightCm, $ageYears, $sex);
        $bodyFatPct = $this->bodyFatPercentage($weightKg, $heightCm, $ageYears, $sex, $impedanceOhm);
        $waterPct = $this->waterPercentage($bodyFatPct, $sex);
        $muscleMassG = $this->muscleMassGrams($weightGrams, $bodyFatPct);
        $boneMassG = $this->boneMassGrams($weightGrams, $sex);
        $visceralFat = $this->visceralFat($bmi, $ageYears, $sex);
        $metabolicAge = $this->metabolicAge($bmr, $ageYears, $sex);

        return [
            'bmi' => $bmi !== null ? round($bmi, 1) : null,
            'body_fat_pct' => $bodyFatPct !== null ? round($bodyFatPct, 2) : null,
            'visceral_fat' => $visceralFat !== null ? round($visceralFat, 1) : null,
            'water_pct' => $waterPct !== null ? round($waterPct, 2) : null,
            'muscle_mass_g' => $muscleMassG,
            'bone_mass_g' => $boneMassG,
            'bmr_kcal' => $bmr !== null ? (int) round($bmr) : null,
            'metabolic_age' => $metabolicAge,
        ];
    }

    private function bmi(float $weightKg, ?float $heightCm): ?float
    {
        if ($heightCm === null || $heightCm <= 0) {
            return null;
        }

        $heightM = $heightCm / 100.0;

        return $weightKg / ($heightM * $heightM);
    }

    private function bmr(float $weightKg, ?float $heightCm, ?int $ageYears, ?SexEnum $sex): ?float
    {
        if ($heightCm === null || $ageYears === null || $sex === null) {
            return null;
        }

        $base = (10.0 * $weightKg) + (6.25 * $heightCm) - (5.0 * $ageYears);

        return match ($sex) {
            SexEnum::Male => $base + 5.0,
            SexEnum::Female => $base - 161.0,
            SexEnum::Other => $base - 78.0,
        };
    }

    private function bodyFatPercentage(
        float $weightKg,
        ?float $heightCm,
        ?int $ageYears,
        ?SexEnum $sex,
        ?int $impedanceOhm,
    ): ?float {
        if ($heightCm === null || $ageYears === null || $sex === null) {
            return null;
        }

        if ($impedanceOhm !== null && $impedanceOhm > 0) {
            $heightM = $heightCm / 100.0;
            $sexConstant = $sex === SexEnum::Male ? 0.0 : 0.5;

            $bodyFat = (1.20 * ($weightKg / ($heightM * $heightM)))
                + (0.23 * $ageYears)
                - (10.8 * (1 - $sexConstant))
                - 5.4
                + (0.01 * $impedanceOhm);

            return $this->clamp($bodyFat, 3.0, 70.0);
        }

        $bmi = $this->bmi($weightKg, $heightCm);

        if ($bmi === null) {
            return null;
        }

        $estimate = (1.20 * $bmi) + (0.23 * $ageYears) - 5.4;
        $estimate -= $sex === SexEnum::Male ? 10.8 : 0.0;

        return $this->clamp($estimate, 3.0, 70.0);
    }

    private function waterPercentage(?float $bodyFatPct, ?SexEnum $sex): ?float
    {
        if ($bodyFatPct === null) {
            return null;
        }

        $leanMassPct = 100.0 - $bodyFatPct;
        $factor = $sex === SexEnum::Female ? 0.55 : 0.62;

        return $this->clamp($leanMassPct * $factor, 25.0, 75.0);
    }

    private function muscleMassGrams(int $weightGrams, ?float $bodyFatPct): ?int
    {
        if ($bodyFatPct === null) {
            return null;
        }

        $leanFraction = (100.0 - $bodyFatPct) / 100.0;

        return (int) round($weightGrams * $leanFraction * 0.85);
    }

    private function boneMassGrams(int $weightGrams, ?SexEnum $sex): ?int
    {
        if ($sex === null) {
            return null;
        }

        $fraction = $sex === SexEnum::Female ? 0.040 : 0.045;

        return (int) round($weightGrams * $fraction);
    }

    private function visceralFat(?float $bmi, ?int $ageYears, ?SexEnum $sex): ?float
    {
        if ($bmi === null || $ageYears === null) {
            return null;
        }

        $base = ($bmi - 18.5) * 0.5;
        $base += $ageYears > 40 ? ($ageYears - 40) * 0.05 : 0.0;
        $base += $sex === SexEnum::Male ? 1.5 : 0.0;

        return $this->clamp($base, 1.0, 30.0);
    }

    private function metabolicAge(?float $bmr, ?int $ageYears, ?SexEnum $sex): ?int
    {
        if ($bmr === null || $ageYears === null || $sex === null) {
            return null;
        }

        $referenceBmr = $sex === SexEnum::Male ? 1700.0 : 1400.0;
        $delta = ($referenceBmr - $bmr) / 25.0;

        return max(15, min(90, (int) round($ageYears + $delta)));
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
