<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Requests\Api\V1\StoreCoachMessageRequest;
use App\Http\Resources\Api\V1\CoachConversationResource;
use App\Http\Resources\Api\V1\CoachMessageResource;
use App\Models\CoachMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Records the user's turn for the coach. Mirrors the web flow: the user message
 * is persisted up-front (out of band) so the dedicated SSE stream endpoint can
 * generate the assistant reply. No AI call happens here, so this works even when
 * no provider keys are configured.
 */
final class MessageController
{
    public function store(StoreCoachMessageRequest $request): JsonResponse
    {
        $user = $request->user();
        $content = $request->validated(StoreCoachMessageRequest::CONTENT);
        $conversationId = $request->validated(StoreCoachMessageRequest::CONVERSATION_ID);

        $conversation = $conversationId !== null
            ? $user->coachConversations()->findOrFail($conversationId)
            : $user->coachConversations()->create(['title' => Str::limit(trim($content), 50, '…')]);

        $message = CoachMessage::query()->create([
            'coach_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $content,
        ]);

        $conversation->touch();

        return response()->json([
            'data' => [
                'conversation' => (new CoachConversationResource($conversation))->resolve($request),
                'message' => (new CoachMessageResource($message))->resolve($request),
            ],
        ], JsonResponse::HTTP_CREATED);
    }
}
