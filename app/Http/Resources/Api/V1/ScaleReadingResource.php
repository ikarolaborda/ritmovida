<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\ScaleReading;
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
            'body_composition' => $this->whenLoaded('bodyComposition', fn () => [
                // Decimal casts serialize as strings; emit JSON numbers so API clients decode floats.
                'bmi' => $this->asFloat($this->bodyComposition?->bmi),
                'body_fat_pct' => $this->asFloat($this->bodyComposition?->body_fat_pct),
                'water_pct' => $this->asFloat($this->bodyComposition?->water_pct),
                'muscle_mass_g' => $this->bodyComposition?->muscle_mass_g,
                'bone_mass_g' => $this->bodyComposition?->bone_mass_g,
                'bmr_kcal' => $this->bodyComposition?->bmr_kcal,
                'metabolic_age' => $this->bodyComposition?->metabolic_age,
                'visceral_fat' => $this->asFloat($this->bodyComposition?->visceral_fat),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function asFloat(int|float|string|null $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
