<?php

declare(strict_types=1);

namespace Tests\Feature\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class GuardsToolFailuresTest extends TestCase
{
    #[Test]
    public function it_degrades_a_throwing_tool_body_to_a_model_visible_error_payload(): void
    {
        $guarded = new class
        {
            use GuardsToolFailures;

            public function run(): string
            {
                return $this->guard('demo_tool', fn (): string => throw new RuntimeException('boom'));
            }
        };

        $payload = json_decode($guarded->run(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $payload);
        $this->assertStringContainsString('demo_tool', $payload['error']);
        // The raw exception message must never reach the model payload.
        $this->assertStringNotContainsString('boom', $payload['error']);
    }

    #[Test]
    public function it_passes_a_successful_body_through_untouched(): void
    {
        $guarded = new class
        {
            use GuardsToolFailures;

            public function run(): string
            {
                return $this->guard('demo_tool', fn (): string => '{"ok":true}');
            }
        };

        $this->assertSame('{"ok":true}', $guarded->run());
    }
}
