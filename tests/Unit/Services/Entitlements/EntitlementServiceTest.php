<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Entitlements;

use App\Models\User;
use App\Services\Entitlements\Contracts\EntitlementSource;
use App\Services\Entitlements\EntitlementService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EntitlementServiceTest extends TestCase
{
    #[Test]
    public function it_reports_free_when_no_source_entitles(): void
    {
        $service = new EntitlementService([
            $this->source('comp', false),
            $this->source('apple', false),
        ]);

        $user = new User;

        $this->assertFalse($service->hasActiveEntitlement($user));
        $this->assertNull($service->entitlementSource($user));

        $plan = $service->planState($user);
        $this->assertFalse($plan->entitled);
        $this->assertSame('Free', $plan->planName());
        $this->assertNull($plan->source);
    }

    #[Test]
    public function it_combines_sources_with_or(): void
    {
        $service = new EntitlementService([
            $this->source('comp', false),
            $this->source('apple', true),
        ]);

        $user = new User;

        $this->assertTrue($service->hasActiveEntitlement($user));
        $this->assertSame('apple', $service->entitlementSource($user));
        $this->assertSame('Pro', $service->planState($user)->planName());
    }

    #[Test]
    public function it_returns_the_first_entitling_source_so_comp_outranks_billed(): void
    {
        $service = new EntitlementService([
            $this->source('comp', true),
            $this->source('apple', true),
        ]);

        $user = new User;

        $this->assertSame('comp', $service->entitlementSource($user));
        $this->assertTrue($service->planState($user)->isComped());
    }

    #[Test]
    public function plan_state_reflects_the_enforcement_flag(): void
    {
        $service = new EntitlementService([$this->source('comp', false)]);
        $user = new User;

        config(['heartbeat.subscriptions.enforce' => false]);
        $this->assertFalse($service->planState($user)->enforcementActive);

        config(['heartbeat.subscriptions.enforce' => true]);
        $this->assertTrue($service->planState($user)->enforcementActive);
    }

    private function source(string $key, bool $entitles): EntitlementSource
    {
        return new class($key, $entitles) implements EntitlementSource
        {
            public function __construct(private string $key, private bool $entitles) {}

            public function key(): string
            {
                return $this->key;
            }

            public function entitles(User $user): bool
            {
                return $this->entitles;
            }
        };
    }
}
