<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Workout;
use App\Models\WorkoutSet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Workout
 */
class WorkoutResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_generated_uuid' => $this->client_generated_uuid,
            'source' => $this->source?->value,
            // Server-derived, never client-trusted. Clients must not re-export a
            // workout where authoritative=false (HealthKit-origin) to prevent loops.
            'authoritative' => $this->source?->isAuthoritative() ?? true,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'perceived_exertion' => $this->perceived_exertion,
            'calories_kcal' => $this->calories_kcal,
            'notes' => $this->notes,
            'sets' => $this->whenLoaded('sets', fn () => $this->sets->map(fn (WorkoutSet $set): array => [
                'id' => $set->id,
                'exercise' => $set->exercise?->name,
                'category' => $set->exercise?->category?->value,
                'reps' => $set->reps,
                'weight_g' => $set->weight_g,
                'duration_s' => $set->duration_s,
                'distance_m' => $set->distance_m,
            ])),
        ];
    }
}
