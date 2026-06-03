<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Ai\AiUsageTelemetryService;
use App\Services\Entitlements\Contracts\EntitlementSource;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AiUsageTelemetryServiceTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = '2026-06';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'heartbeat.timezone' => 'UTC',
            'heartbeat.subscriptions.telemetry.cost_per_call.estimations' => 0.002,
            'heartbeat.subscriptions.telemetry.cost_per_call.coach_messages' => 0.01,
            'heartbeat.subscriptions.paid.estimations_limit' => 1000,
            'heartbeat.subscriptions.paid.coach_messages_limit' => 1000,
        ]);
    }

    /**
     * @param  list<int>  $entitledIds
     */
    private function telemetry(array $entitledIds = []): AiUsageTelemetryService
    {
        $source = new class($entitledIds) implements EntitlementSource
        {
            /** @param list<int> $ids */
            public function __construct(private array $ids) {}

            public function key(): string
            {
                return 'test';
            }

            public function entitles(User $user): bool
            {
                return in_array($user->id, $this->ids, true);
            }
        };

        return new AiUsageTelemetryService(new EntitlementService([$source]));
    }

    private function recordUsage(User $user, AiFeatureEnum $feature, int $times, string $period = self::PERIOD): void
    {
        AiUsage::factory()
            ->feature($feature)
            ->count($times)
            ->create(['user_id' => $user->id, 'usage_period' => $period]);
    }

    #[Test]
    public function a_consuming_user_with_no_entitlement_is_segmented_free_with_estimated_cost(): void
    {
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::MealEstimate, 3);
        $this->recordUsage($user, AiFeatureEnum::WorkoutSuggest, 2);

        $rows = $this->telemetry()->report(self::PERIOD);

        $this->assertCount(1, $rows);
        $this->assertSame('free', $rows[0]['segment']);
        $this->assertFalse($rows[0]['entitled']);
        $this->assertSame(5, $rows[0]['estimations_used']);
        $this->assertSame(0, $rows[0]['coach_messages_used']);
        // Both estimate features share the estimations pool: 5 * 0.002.
        $this->assertSame(0.01, $rows[0]['estimated_cost_usd']);
    }

    #[Test]
    public function an_entitled_user_below_every_pool_cap_is_segmented_paid_under_cap(): void
    {
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::CoachMessage, 4);

        $rows = $this->telemetry(entitledIds: [$user->id])->report(self::PERIOD);

        $this->assertSame('paid_under_cap', $rows[0]['segment']);
        $this->assertTrue($rows[0]['entitled']);
        $this->assertSame(4, $rows[0]['coach_messages_used']);
    }

    #[Test]
    public function an_entitled_user_is_paid_over_cap_the_moment_a_pool_reaches_its_limit(): void
    {
        config(['heartbeat.subscriptions.paid.coach_messages_limit' => 2]);
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::CoachMessage, 2);

        $rows = $this->telemetry(entitledIds: [$user->id])->report(self::PERIOD);

        // Boundary: used == limit is over the cap (the gate allows only while used < limit).
        $this->assertSame('paid_over_cap', $rows[0]['segment']);
    }

    #[Test]
    public function an_entitled_user_one_below_the_cap_is_still_paid_under_cap(): void
    {
        config(['heartbeat.subscriptions.paid.coach_messages_limit' => 3]);
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::CoachMessage, 2);

        $rows = $this->telemetry(entitledIds: [$user->id])->report(self::PERIOD);

        $this->assertSame('paid_under_cap', $rows[0]['segment']);
    }

    #[Test]
    public function estimated_cost_sums_each_pool_at_its_own_per_call_rate(): void
    {
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::MealEstimate, 5);
        $this->recordUsage($user, AiFeatureEnum::CoachMessage, 3);

        $rows = $this->telemetry()->report(self::PERIOD);

        // 5 estimations * 0.002 + 3 coach * 0.01 = 0.01 + 0.03 = 0.04.
        $this->assertSame(0.04, $rows[0]['estimated_cost_usd']);
    }

    #[Test]
    public function the_report_is_scoped_to_a_single_period(): void
    {
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::MealEstimate, 2, self::PERIOD);
        $this->recordUsage($user, AiFeatureEnum::MealEstimate, 9, '2026-05');

        $rows = $this->telemetry()->report(self::PERIOD);

        $this->assertSame(2, $rows[0]['estimations_used']);
    }

    #[Test]
    public function users_with_no_usage_in_the_period_are_excluded(): void
    {
        User::factory()->create();

        $this->assertSame([], $this->telemetry()->report(self::PERIOD));
    }

    #[Test]
    public function an_entitled_user_with_no_usage_does_not_appear_in_the_cohort(): void
    {
        $entitled = User::factory()->create();

        $summary = $this->telemetry(entitledIds: [$entitled->id])->summary(self::PERIOD);

        $this->assertSame([], $this->telemetry(entitledIds: [$entitled->id])->report(self::PERIOD));
        $this->assertSame(0, $summary['active_users']);
        $this->assertSame(0.0, $summary['estimated_cost_usd']);
    }

    #[Test]
    public function rows_are_ordered_by_estimated_cost_descending(): void
    {
        $cheap = User::factory()->create();
        $expensive = User::factory()->create();
        $this->recordUsage($cheap, AiFeatureEnum::MealEstimate, 1);
        $this->recordUsage($expensive, AiFeatureEnum::CoachMessage, 10);

        $rows = $this->telemetry()->report(self::PERIOD);

        $this->assertSame($expensive->id, $rows[0]['user_id']);
        $this->assertSame($cheap->id, $rows[1]['user_id']);
    }

    #[Test]
    public function summary_counts_each_segment_and_totals_the_estimated_cost(): void
    {
        config(['heartbeat.subscriptions.paid.coach_messages_limit' => 2]);

        $free = User::factory()->create();
        $paidUnder = User::factory()->create();
        $paidOver = User::factory()->create();

        $this->recordUsage($free, AiFeatureEnum::CoachMessage, 1);        // 0.01, free
        $this->recordUsage($paidUnder, AiFeatureEnum::CoachMessage, 1);   // 0.01, paid_under_cap
        $this->recordUsage($paidOver, AiFeatureEnum::CoachMessage, 2);    // 0.02, paid_over_cap

        $summary = $this->telemetry(entitledIds: [$paidUnder->id, $paidOver->id])->summary(self::PERIOD);

        $this->assertSame(self::PERIOD, $summary['period']);
        $this->assertSame(3, $summary['active_users']);
        $this->assertSame(['free' => 1, 'paid_under_cap' => 1, 'paid_over_cap' => 1], $summary['segments']);
        $this->assertSame(1, $summary['over_cap_users']);
        $this->assertSame(0.04, $summary['estimated_cost_usd']);
    }
}
