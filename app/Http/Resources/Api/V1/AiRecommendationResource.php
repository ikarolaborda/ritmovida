<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\AiRecommendation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiRecommendation
 */
class AiRecommendationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind?->value,
            'title' => $this->title,
            'body_md' => $this->body_md,
            'generated_at' => $this->generated_at?->toIso8601String(),
            'sources' => $this->sources,
        ];
    }
}
