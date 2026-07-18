<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\BloodGlucoseReading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BloodGlucoseReading
 */
final class BloodGlucoseReadingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'measured_at' => $this->measured_at?->toIso8601String(),
            'recorded_date' => $this->recorded_date?->toDateString(),
            'period' => $this->period?->value,
            'measurement_context' => $this->measurement_context?->value,
            'value_mg_dl' => $this->value_mg_dl,
            'value_mmol_l' => $this->valueInMillimolesPerLiter(),
            'source' => $this->source,
            'notes' => $this->notes,
            'safety_level' => match (true) {
                $this->value_mg_dl < 54 => 'urgent_low',
                $this->value_mg_dl < 70 => 'low',
                default => null,
            },
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
