<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\CoachConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CoachConversation
 */
class CoachConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'messages' => CoachMessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
