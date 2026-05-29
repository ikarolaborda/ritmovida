<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Goal;
use App\Services\Health\GoalProgressCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Goal
 */
class GoalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            // decimal:2 serializes as a string; cast so clients get a number.
            'target_value' => (float) $this->target_value,
            'period' => $this->period->value,
            'status' => $this->status->value,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            // Live progress from real tracked data, reusing the same service the web UI
            // and the coach tool consume (single source of truth for goal progress).
            'progress' => app(GoalProgressCalculator::class)->forGoal($this->resource),
        ];
    }
}
