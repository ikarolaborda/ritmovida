<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Resources\Api\V1\AiRecommendationResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class RecommendationController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $limit = min(max((int) $request->integer('limit', 20), 1), 50);

        $recommendations = $request->user()
            ->aiRecommendations()
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return AiRecommendationResource::collection($recommendations);
    }
}
