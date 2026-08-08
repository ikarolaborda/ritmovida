<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\TherapySlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TherapySlot
 */
final class TherapySlotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'practitioner_timezone' => $this->practitioner_timezone,
        ];
    }
}
