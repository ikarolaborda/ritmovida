<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Enums\SexEnum;
use App\Models\BodyComposition;
use App\Models\ScaleReading;
use App\Services\Health\BodyMetricGuide;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ScaleReading
 */
class ScaleReadingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'measured_at' => $this->measured_at?->toIso8601String(),
            'weight_g' => $this->weight_g,
            'weight_kg' => $this->weightInKg(),
            'impedance_ohm' => $this->impedance_ohm,
            'stabilized' => (bool) $this->stabilized,
            'source' => $this->source?->value,
            'external_uuid' => $this->external_uuid,
            // Clients use this to know which records they may re-export to an
            // external store: HealthKit-origin readings are non-authoritative.
            'authoritative' => $this->source?->isAuthoritative() ?? true,
            'device_address' => $this->device_address,
            'body_composition' => $this->whenLoaded('bodyComposition', function (): array {
                $bc = $this->bodyComposition;
                $sex = auth()->user()?->profile?->sex;

                return [
                    // Decimal casts serialize as strings; emit JSON numbers so API clients decode floats.
                    'bmi' => $this->asFloat($bc?->bmi),
                    'body_fat_pct' => $this->asFloat($bc?->body_fat_pct),
                    'water_pct' => $this->asFloat($bc?->water_pct),
                    'protein_pct' => $this->asFloat($bc?->protein_pct),
                    'muscle_mass_g' => $bc?->muscle_mass_g,
                    'fat_free_mass_g' => $bc?->fat_free_mass_g,
                    'ffmi' => $this->asFloat($bc?->ffmi),
                    'ffmi_normalized' => $this->asFloat($bc?->ffmi_normalized),
                    'bone_mass_g' => $bc?->bone_mass_g,
                    'bmr_kcal' => $bc?->bmr_kcal,
                    'metabolic_age' => $bc?->metabolic_age,
                    'visceral_fat' => $this->asFloat($bc?->visceral_fat),
                    'body_score' => $bc?->body_score,
                    'ideal_weight_g' => $bc?->ideal_weight_g,
                    // Lean-preserving alternative to the height-only BMI-22
                    // reference: the weight band that keeps current fat-free
                    // mass inside the sex-default target body-fat band.
                    'target_weight_range' => BodyMetricGuide::targetWeightRangeGrams($bc?->fat_free_mass_g, $sex),
                    'body_type' => $bc?->body_type,
                    'body_type_label' => $this->bodyTypeLabel($bc?->body_type),
                    // The server owns the medical thresholds; clients render the gauge bars from these
                    // instead of duplicating (and drifting from) the classification logic.
                    'gauges' => $bc !== null ? $this->gauges($bc, $sex) : [],
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function asFloat(int|float|string|null $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function gauges(BodyComposition $bc, ?SexEnum $sex): array
    {
        $metrics = [
            ['bmi', ''],
            ['body_fat_pct', '%'],
            ['water_pct', '%'],
            ['protein_pct', '%'],
            ['visceral_fat', ''],
            ['ffmi_normalized', ''],
        ];

        $gauges = [];

        foreach ($metrics as [$key, $unit]) {
            $value = $this->asFloat($bc->{$key});

            if ($value === null) {
                continue;
            }

            [$min, $max] = BodyMetricGuide::scale($key);
            $status = BodyMetricGuide::classify($key, $value, $sex);

            $gauges[] = [
                'key' => $key,
                'value' => $value,
                'unit' => $unit,
                'min' => $min,
                'max' => $max,
                'bands' => array_map(
                    fn (array $band): array => [
                        'status' => $band[0],
                        'from' => $band[1],
                        'to' => $band[2],
                        'color' => $band[3],
                    ],
                    BodyMetricGuide::bands($key, $sex),
                ),
                'status' => $status,
                'status_label' => $this->statusLabel($status),
            ];
        }

        return $gauges;
    }

    private function statusLabel(?string $status): ?string
    {
        $label = match ($status) {
            'low' => __('Low'),
            'normal' => __('Normal'),
            'increased' => __('Increased'),
            'high' => __('High'),
            'insufficient' => __('Insufficient'),
            'great' => __('Great'),
            'optimal' => __('Optimal'),
            default => null,
        };

        return $label === null ? null : (string) $label;
    }

    private function bodyTypeLabel(?string $type): ?string
    {
        $label = match ($type) {
            'lean' => __('Lean'),
            'balanced' => __('Balanced'),
            'muscular' => __('Muscular'),
            'thick_set' => __('Thick-set'),
            'lacks_exercise' => __('Lacks exercise'),
            'overweight' => __('Overweight'),
            'obese' => __('Obese'),
            default => null,
        };

        return $label === null ? null : (string) $label;
    }
}
