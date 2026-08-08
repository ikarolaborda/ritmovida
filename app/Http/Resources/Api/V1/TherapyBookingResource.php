<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\TherapyBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TherapyBooking
 */
final class TherapyBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'reason_code' => $this->reason_code->value,
            'client_timezone' => $this->client_timezone,
            'booked_at' => $this->booked_at->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'slot' => new TherapySlotResource($this->whenLoaded('slot')),
        ];
    }
}
