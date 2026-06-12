<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools\Concerns;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tool bodies execute inside the single streamed Prism request: one uncaught
 * exception aborts the entire SSE turn and the user sees a dead chat. Guarded
 * tools degrade to a model-visible error payload instead, so the coach keeps
 * answering from whatever other data is available.
 */
trait GuardsToolFailures
{
    private function guard(string $tool, callable $body): string
    {
        try {
            return $body();
        } catch (Throwable $exception) {
            Log::warning('coach.tool_failed', [
                'tool' => $tool,
                'exception' => $exception::class,
                'error' => $exception->getMessage(),
            ]);

            return json_encode([
                'error' => 'The '.$tool.' tool is temporarily unavailable. Answer from the other available data and briefly mention the gap.',
            ], JSON_THROW_ON_ERROR);
        }
    }
}
