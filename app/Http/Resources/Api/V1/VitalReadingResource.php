<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\VitalReading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VitalReading
 */
final class VitalReadingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'measured_at' => $this->measured_at?->toIso8601String(),
            'kind' => $this->kind?->value,
            'primary_value' => $this->primary_value,
            'secondary_value' => $this->secondary_value,
            'unit' => $this->unit,
            'source' => $this->source,
            // HealthKit-origin samples are non-authoritative (never re-export them).
            'authoritative' => $this->source !== 'healthkit',
            'external_uuid' => $this->external_uuid,
            'raw' => $this->raw,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
