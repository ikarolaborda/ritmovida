<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Resources\Api\V1\CoachConversationResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ConversationController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $limit = min(max((int) $request->integer('limit', 20), 1), 50);

        $conversations = $request->user()
            ->coachConversations()
            ->with('messages')
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();

        return CoachConversationResource::collection($conversations);
    }
}
