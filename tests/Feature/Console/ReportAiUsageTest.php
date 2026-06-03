<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

final class ReportAiUsageTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = '2026-06';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'heartbeat.subscriptions.telemetry.cost_per_call.estimations' => 0.002,
            'heartbeat.subscriptions.telemetry.cost_per_call.coach_messages' => 0.01,
            'heartbeat.subscriptions.paid.estimations_limit' => 1000,
            'heartbeat.subscriptions.paid.coach_messages_limit' => 2,
        ]);
    }

    private function recordUsage(User $user, AiFeatureEnum $feature, int $times): void
    {
        AiUsage::factory()
            ->feature($feature)
            ->count($times)
            ->create(['user_id' => $user->id, 'usage_period' => self::PERIOD]);
    }

    /**
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    private function runJson(): array
    {
        Artisan::call('subscriptions:usage-report', ['--period' => self::PERIOD, '--json' => true]);

        return json_decode(Artisan::output(), true);
    }

    #[Test]
    public function it_segments_a_comped_over_cap_user_and_a_free_user_via_json(): void
    {
        $free = User::factory()->create();
        $paidOver = User::factory()->create(['subscription_comped_at' => now()]);
        $this->recordUsage($free, AiFeatureEnum::MealEstimate, 3);
        $this->recordUsage($paidOver, AiFeatureEnum::CoachMessage, 2);

        $payload = $this->runJson();

        $this->assertSame(2, $payload['summary']['active_users']);
        $this->assertSame(['free' => 1, 'paid_under_cap' => 0, 'paid_over_cap' => 1], $payload['summary']['segments']);
        $this->assertSame(1, $payload['summary']['over_cap_users']);

        $bySegment = array_column($payload['rows'], null, 'segment');
        $this->assertSame(2, $bySegment['paid_over_cap']['coach_messages_used']);
        $this->assertTrue($bySegment['paid_over_cap']['entitled']);
        $this->assertSame(3, $bySegment['free']['estimations_used']);
        $this->assertFalse($bySegment['free']['entitled']);
        $this->assertSame(0.006, $bySegment['free']['estimated_cost_usd']);
    }

    #[Test]
    public function it_rejects_a_malformed_period(): void
    {
        $this->artisan('subscriptions:usage-report', ['--period' => 'June'])
            ->assertExitCode(Command::INVALID);
    }

    #[Test]
    public function it_renders_a_human_readable_header(): void
    {
        $user = User::factory()->create();
        $this->recordUsage($user, AiFeatureEnum::MealEstimate, 1);

        $this->artisan('subscriptions:usage-report', ['--period' => self::PERIOD])
            ->expectsOutputToContain('AI usage telemetry — '.self::PERIOD)
            ->assertSuccessful();
    }
}
