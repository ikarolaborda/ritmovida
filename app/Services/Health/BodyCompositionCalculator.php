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
 *     protein_pct: float|null,
 *     muscle_mass_g: int|null,
 *     fat_free_mass_g: int|null,
 *     ffmi: float|null,
 *     ffmi_normalized: float|null,
 *     bone_mass_g: int|null,
 *     bmr_kcal: int|null,
 *     metabolic_age: int|null,
 *     ideal_weight_g: int|null,
 *     body_type: string|null,
 *     body_score: int|null,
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
        // A non-positive weight is a "weight removed" / step-off frame, not a
        // real measurement; deriving metrics from it produces nonsense.
        if ($weightGrams <= 0) {
            return $this->nullEstimate();
        }

        $weightKg = $weightGrams / 1000.0;
        $heightCm = $profile?->height_cm !== null ? (float) $profile->height_cm : null;
        $ageYears = $profile?->dob !== null ? (int) $profile->dob->diffInYears(now()) : null;
        $sex = $profile?->sex;

        $bmi = $this->bmi($weightKg, $heightCm);
        $bmr = $this->bmr($weightKg, $heightCm, $ageYears, $sex);
        $bodyFatPct = $this->bodyFatPercentage($weightKg, $heightCm, $ageYears, $sex, $impedanceOhm);
        $waterPct = $this->waterPercentage($bodyFatPct, $sex);
        $muscleMassG = $this->muscleMassGrams($weightGrams, $bodyFatPct);
        $fatFreeMassG = $this->fatFreeMassGrams($weightGrams, $bodyFatPct);
        [$ffmi, $ffmiNormalized] = $this->fatFreeMassIndices($fatFreeMassG, $heightCm);
        $boneMassG = $this->boneMassGrams($weightGrams, $sex);
        $proteinPct = $this->proteinPercentage($weightGrams, $bodyFatPct, $waterPct, $boneMassG);
        $visceralFat = $this->visceralFat($bmi, $ageYears, $sex);
        $metabolicAge = $this->metabolicAge($bmr, $ageYears, $sex);
        $idealWeightG = $this->idealWeightGrams($heightCm);

        $bmiValue = $bmi !== null ? round($bmi, 1) : null;
        $bodyFatValue = $bodyFatPct !== null ? round($bodyFatPct, 2) : null;
        $waterValue = $waterPct !== null ? round($waterPct, 2) : null;
        $proteinValue = $proteinPct !== null ? round($proteinPct, 2) : null;
        $visceralValue = $visceralFat !== null ? round($visceralFat, 1) : null;

        $bodyScore = BodyMetricGuide::bodyScore([
            'bmi' => $bmiValue,
            'body_fat_pct' => $bodyFatValue,
            'water_pct' => $waterValue,
            'protein_pct' => $proteinValue,
            'visceral_fat' => $visceralValue,
        ], $sex);

        return [
            'bmi' => $bmiValue,
            'body_fat_pct' => $bodyFatValue,
            'visceral_fat' => $visceralValue,
            'water_pct' => $waterValue,
            'protein_pct' => $proteinValue,
            'muscle_mass_g' => $muscleMassG,
            'fat_free_mass_g' => $fatFreeMassG,
            'ffmi' => $ffmi,
            'ffmi_normalized' => $ffmiNormalized,
            'bone_mass_g' => $boneMassG,
            'bmr_kcal' => $bmr !== null ? (int) round($bmr) : null,
            'metabolic_age' => $metabolicAge,
            'ideal_weight_g' => $idealWeightG,
            'body_type' => $this->bodyType($bmiValue, $bodyFatValue, $sex),
            'body_score' => $bodyScore,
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

    private function fatFreeMassGrams(int $weightGrams, ?float $bodyFatPct): ?int
    {
        if ($bodyFatPct === null) {
            return null;
        }

        return (int) round($weightGrams * (100.0 - $bodyFatPct) / 100.0);
    }

    /**
     * FFMI = fat-free mass (kg) / height (m)². The normalized variant adds the
     * Kouri et al. (1995) correction of 6.3 × (1.8 − height) so values are
     * comparable across statures. Fitness reference numbers, not diagnoses.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function fatFreeMassIndices(?int $fatFreeMassG, ?float $heightCm): array
    {
        if ($fatFreeMassG === null || $heightCm === null || $heightCm <= 0) {
            return [null, null];
        }

        $heightM = $heightCm / 100.0;
        $ffmi = ($fatFreeMassG / 1000.0) / ($heightM * $heightM);

        return [round($ffmi, 1), round($ffmi + 6.3 * (1.8 - $heightM), 1)];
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

    /**
     * Protein sits in the lean mass that is neither water nor bone mineral:
     * protein% ≈ 100 − fat% − water% − bone%. Matches the Mi/Zepp readout.
     */
    private function proteinPercentage(int $weightGrams, ?float $bodyFatPct, ?float $waterPct, ?int $boneMassG): ?float
    {
        if ($bodyFatPct === null || $waterPct === null || $boneMassG === null || $weightGrams <= 0) {
            return null;
        }

        $bonePct = $boneMassG / $weightGrams * 100.0;

        return $this->clamp(100.0 - $bodyFatPct - $waterPct - $bonePct, 5.0, 30.0);
    }

    private function idealWeightGrams(?float $heightCm): ?int
    {
        if ($heightCm === null || $heightCm <= 0) {
            return null;
        }

        $heightM = $heightCm / 100.0;

        return (int) round(22.0 * $heightM * $heightM * 1000.0);
    }

    /**
     * Body type from the BMI band × body-fat band grid, mirroring the Mi/Zepp
     * silhouettes (e.g. "thick_set" = sturdy build with elevated fat).
     */
    private function bodyType(?float $bmi, ?float $bodyFatPct, ?SexEnum $sex): ?string
    {
        $bmiBand = BodyMetricGuide::classify('bmi', $bmi, $sex);
        $fatBand = BodyMetricGuide::classify('body_fat_pct', $bodyFatPct, $sex);

        if ($bmiBand === null || $fatBand === null) {
            return null;
        }

        $fatElevated = $fatBand === 'increased' || $fatBand === 'high';

        return match (true) {
            $bmiBand === 'high' && $fatBand === 'high' => 'obese',
            $bmiBand === 'high' => 'overweight',
            $bmiBand === 'increased' && $fatElevated => 'thick_set',
            $bmiBand === 'increased' => 'muscular',
            $bmiBand === 'normal' && $fatElevated => 'lacks_exercise',
            $bmiBand === 'normal' && $fatBand === 'low' => 'muscular',
            $bmiBand === 'normal' => 'balanced',
            $fatElevated => 'lacks_exercise',
            default => 'lean',
        };
    }

    /**
     * @return BodyCompositionEstimate
     */
    private function nullEstimate(): array
    {
        return [
            'bmi' => null,
            'body_fat_pct' => null,
            'visceral_fat' => null,
            'water_pct' => null,
            'protein_pct' => null,
            'muscle_mass_g' => null,
            'fat_free_mass_g' => null,
            'ffmi' => null,
            'ffmi_normalized' => null,
            'bone_mass_g' => null,
            'bmr_kcal' => null,
            'metabolic_age' => null,
            'ideal_weight_g' => null,
            'body_type' => null,
            'body_score' => null,
        ];
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
