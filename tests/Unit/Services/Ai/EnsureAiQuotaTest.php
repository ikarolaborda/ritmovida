<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\User;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Ai\FeatureUsageService;
use App\Services\Entitlements\Contracts\EntitlementSource;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class EnsureAiQuotaTest extends TestCase
{
    use RefreshDatabase;

    private function quota(bool $entitled = false, bool $throws = false): EnsureAiQuota
    {
        $source = new class($entitled, $throws) implements EntitlementSource
        {
            public function __construct(private bool $entitled, private bool $throws) {}

            public function key(): string
            {
                return 'test';
            }

            public function entitles(User $user): bool
            {
                if ($this->throws) {
                    throw new RuntimeException('lookup down');
                }

                return $this->entitled;
            }
        };

        return new EnsureAiQuota(new EntitlementService([$source]), new FeatureUsageService);
    }

    #[Test]
    public function entitled_users_get_a_generous_paid_fair_use_cap_not_unlimited(): void
    {
        config(['heartbeat.subscriptions.paid.estimations_limit' => 1000]);

        $decision = $this->quota(entitled: true)->evaluate(User::factory()->create(), AiFeatureEnum::MealEstimate);

        $this->assertTrue($decision->allowed);
        $this->assertTrue($decision->entitled);
        $this->assertSame('entitled', $decision->reason);
        $this->assertSame(1000, $decision->limit);
        $this->assertSame(1000, $decision->remaining);
        $this->assertFalse($decision->shouldBlock());
    }

    #[Test]
    public function an_entitled_user_over_the_paid_cap_blocks_only_when_enforcement_is_on(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.paid.estimations_limit' => 1,
        ]);
        $user = User::factory()->create();
        (new FeatureUsageService)->recordUsage($user, AiFeatureEnum::MealEstimate, 'a');

        $decision = $this->quota(entitled: true)->evaluate($user, AiFeatureEnum::MealEstimate);

        $this->assertFalse($decision->allowed);
        $this->assertTrue($decision->entitled);
        $this->assertSame('paid_quota_exceeded', $decision->reason);
        $this->assertSame(0, $decision->remaining);
        $this->assertTrue($decision->shouldBlock());

        // A paid user who hit the fair-use cap has nothing to upgrade to — no plan-page upsell.
        $payload = $decision->toArray();
        $this->assertNull($payload['upgrade_url']);
        $this->assertSame('paid_quota_exceeded', $payload['reason']);
    }

    #[Test]
    public function a_free_user_deny_payload_still_links_to_the_plan_page(): void
    {
        config(['heartbeat.subscriptions.free.estimations_limit' => 0]);

        $payload = $this->quota()->evaluate(User::factory()->create(), AiFeatureEnum::MealEstimate)->toArray();

        $this->assertSame(route('plan'), $payload['upgrade_url']);
        $this->assertSame('quota_exceeded', $payload['reason']);
    }

    #[Test]
    public function a_free_user_within_the_limit_is_allowed(): void
    {
        config(['heartbeat.subscriptions.free.estimations_limit' => 3]);

        $decision = $this->quota()->evaluate(User::factory()->create(), AiFeatureEnum::MealEstimate);

        $this->assertTrue($decision->allowed);
        $this->assertSame('within_quota', $decision->reason);
        $this->assertSame(3, $decision->limit);
        $this->assertSame(0, $decision->used);
        $this->assertSame(3, $decision->remaining);
    }

    #[Test]
    public function a_free_user_at_the_limit_is_not_allowed(): void
    {
        config(['heartbeat.subscriptions.free.estimations_limit' => 2]);
        $user = User::factory()->create();
        $usage = new FeatureUsageService;
        $usage->recordUsage($user, AiFeatureEnum::MealEstimate, 'a');
        $usage->recordUsage($user, AiFeatureEnum::WorkoutSuggest, 'b');

        $decision = $this->quota()->evaluate($user, AiFeatureEnum::MealEstimate);

        $this->assertFalse($decision->allowed);
        $this->assertSame('quota_exceeded', $decision->reason);
        $this->assertSame(0, $decision->remaining);
    }

    #[Test]
    public function should_block_is_false_when_enforcement_is_off_even_over_the_limit(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => false,
            'heartbeat.subscriptions.free.estimations_limit' => 1,
        ]);
        $user = User::factory()->create();
        (new FeatureUsageService)->recordUsage($user, AiFeatureEnum::MealEstimate, 'a');

        $decision = $this->quota()->evaluate($user, AiFeatureEnum::MealEstimate);

        $this->assertFalse($decision->allowed);
        $this->assertFalse($decision->shouldBlock());
    }

    #[Test]
    public function should_block_is_true_only_when_enforcement_is_on_and_over_the_limit(): void
    {
        config([
            'heartbeat.subscriptions.enforce' => true,
            'heartbeat.subscriptions.free.estimations_limit' => 1,
        ]);
        $user = User::factory()->create();
        (new FeatureUsageService)->recordUsage($user, AiFeatureEnum::MealEstimate, 'a');

        $decision = $this->quota()->evaluate($user, AiFeatureEnum::MealEstimate);

        $this->assertTrue($decision->shouldBlock());
    }

    #[Test]
    public function it_fails_open_when_the_entitlement_lookup_throws(): void
    {
        config(['heartbeat.subscriptions.enforce' => true]);

        $decision = $this->quota(throws: true)->evaluate(User::factory()->create(), AiFeatureEnum::CoachMessage);

        $this->assertTrue($decision->allowed);
        $this->assertSame('lookup_failed', $decision->reason);
        $this->assertFalse($decision->shouldBlock());
    }
}
