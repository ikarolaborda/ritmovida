<?php

declare(strict_types=1);

namespace App\Http\Controllers\Coach;

use App\Agents\HealthCoach\HealthCoachAgent;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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
    public function __invoke(Request $request, CoachConversation $conversation): StreamedResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);

        return response()->stream(function () use ($request, $conversation): void {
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

                $aborted = false;
                $partial = '';

                foreach ((new HealthCoachAgent($request->user()))->streamReply($conversation) as $delta) {
                    $partial .= $delta;
                    $frame(json_encode(['delta' => $delta], JSON_THROW_ON_ERROR));

                    if (connection_aborted() !== 0) {
                        $aborted = true;
                        break;
                    }
                }

                if ($aborted) {
                    // Breaking the loop abandons the agent generator before its
                    // own persist runs, so record a defined turn here. Keep what
                    // was already streamed (don't discard or contradict it); only
                    // fall back to a generic notice when nothing was produced.
                    CoachMessage::query()->create([
                        'coach_conversation_id' => $conversation->id,
                        'role' => 'assistant',
                        'content' => $partial !== ''
                            ? $partial
                            : __('The reply was interrupted — please ask again.'),
                    ]);

                    return;
                }

                $frame('{}', 'done');
            } catch (\Throwable $exception) {
                Log::error('coach.sse_failed', [
                    'user_id' => $conversation->user_id,
                    'conversation_id' => $conversation->id,
                    'error' => $exception->getMessage(),
                ]);

                CoachMessage::query()->create([
                    'coach_conversation_id' => $conversation->id,
                    'role' => 'assistant',
                    'content' => __("I couldn't reach the coach service: :error", ['error' => $exception->getMessage()]),
                ]);

                $frame(json_encode(['message' => __('I couldn\'t reach the coach service.')], JSON_THROW_ON_ERROR), 'error');
            } finally {
                $lock->release();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
