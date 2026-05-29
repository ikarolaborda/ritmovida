<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializes one derived timeline item produced by HistoryFeed. The underlying
 * resource is a plain array, so fields are read by key and explicitly
 * whitelisted — the internal sort_key is intentionally never emitted.
 */
class HistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'occurred_at' => $this->resource['occurred_at'],
            'kind' => $this->resource['kind'],
            'icon' => $this->resource['icon'],
            'title' => $this->resource['title'],
            'summary' => $this->resource['summary'],
        ];
    }
}
