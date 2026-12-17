<?php

declare(strict_types=1);

namespace App\Http\Controllers\Coach;

use App\Agents\HealthCoach\HealthCoachAgent;
use App\Enums\AiFeatureEnum;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Services\Ai\EnsureAiQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the coach's assistant reply for a conversation as Server-Sent Events.
 *
 * This is a dedicated streaming endpoint, separate from Livewire — Livewire's
 * $this->stream() flushes output inside its own update response, which fatals
 * under nginx+php-fpm ("headers already sent"). A StreamedResponse owns the
 * whole response, so token streaming is safe here. `X-Accel-Buffering: no` tells
 * nginx not to buffer this response (no nginx rebuild needed). The agent
 * persists the assistant message once generation completes.
 */
final class StreamCoachReplyController
{
    public function __construct(private readonly EnsureAiQuota $quota) {}

    public function __invoke(Request $request, CoachConversation $conversation): Response
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);

        // The free-tier check runs before the stream commits: once a 200 text/event-stream is sent
        // it can't be turned into a 429, so this is the only place blocking can happen. Fails open
        // (shouldBlock is false while enforcement is OFF), so the rollout never locks anyone out.
        $decision = $this->quota->evaluate($request->user(), AiFeatureEnum::CoachMessage);

        if ($decision->shouldBlock()) {
            return response()->json($decision->toArray(), JsonResponse::HTTP_TOO_MANY_REQUESTS);
        }

        // Stream callbacks run after the API middleware restores the application locale.
        $locale = $request->routeIs('api.*') ? app()->getLocale() : null;

        return response()->stream(function () use ($request, $conversation, $locale): void {
            @set_time_limit(130);

            // Survive a client disconnect long enough to record a defined state
            // rather than being SIGKILLed mid-generation by php-fpm.
            ignore_user_abort(true);

            $frame = function (string $data, ?string $event = null): void {
                if ($event !== null) {
                    echo 'event: '.$event."\n";
                }

                echo 'data: '.$data."\n\n";

                if (ob_get_level() > 0) {
                    @ob_flush();
                }

                flush();
            };

            // Atomic per-conversation lock so concurrent requests (double-click,
            // retry, multiple tabs) can't both generate a reply.
            $lock = Cache::lock('coach-stream:'.$conversation->id, 130);

            if (! $lock->get()) {
                $frame('{}', 'done');

                return;
            }

            $generated = false;
            $turnId = null;

            try {
                // Only generate when the latest turn is an unanswered user
                // message (prevents a duplicate reply on retry/reopen). Query
                // directly — the messages() relation carries its own ordering.
                $last = CoachMessage::query()
                    ->where('coach_conversation_id', $conversation->id)
                    ->orderByDesc('id')
                    ->first();

                if ($last === null || $last->role !== 'user') {
                    $frame('{}', 'done');

                    return;
                }

                // Key the usage record to the user turn being answered, so a reconnect/retry of the
                // same turn meters once while each new question meters anew.
                $turnId = $last->id;

                // A client disconnect mid-stream is a transport concern only.
                // ignore_user_abort keeps the worker alive so the generator runs
                // to completion and HealthCoachAgent::streamReply persists the
                // FULL reply — leaving the client a complete answer on the next
                // load instead of the truncated turn a mid-loop break would save.
                // Frames written after a disconnect are harmlessly discarded.
                foreach ((new HealthCoachAgent($request->user(), $locale))->streamReply($conversation) as $delta) {
                    $frame(json_encode(['delta' => $delta], JSON_THROW_ON_ERROR));
                }

                // Generation finished cleanly — only now is this a metered, successful turn. The
                // catch path (provider error) leaves this false, so a failed call is never charged.
                $generated = true;

                $frame('{}', 'done');
            } catch (\Throwable $exception) {
                Log::error('coach.sse_failed', [
                    'user_id' => $conversation->user_id,
                    'conversation_id' => $conversation->id,
                    'exception' => $exception::class,
                    'error' => $exception->getMessage(),
                ]);

                /*
                 * Persist NOTHING on failure: the unanswered user message stays
                 * last, so a retry regenerates instead of being blocked by an
                 * error bubble frozen into the history (which also leaked raw
                 * exception text to the user).
                 */
                $frame(json_encode(['message' => __('I couldn\'t reach the coach service.', [], $locale)], JSON_THROW_ON_ERROR), 'error');
            } finally {
                $lock->release();

                // Metering is isolated so a persistence hiccup can never corrupt a delivered stream.
                if ($generated && $turnId !== null) {
                    $this->quota->recordTurn($request->user(), AiFeatureEnum::CoachMessage, $turnId);
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
