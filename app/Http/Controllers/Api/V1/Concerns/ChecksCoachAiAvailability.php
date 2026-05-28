<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Concerns;

trait ChecksCoachAiAvailability
{
    /**
     * Whether an API key is configured for the coach's AI provider. The estimate/suggest
     * endpoints degrade to an empty result when it isn't, so the mobile client gets a clean
     * 200 ("AI off") instead of a 500 from an unconfigured Prism call.
     */
    private function coachAiConfigured(): bool
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');

        return filled(config('prism.providers.'.$provider.'.api_key'));
    }
}
