<?php

declare(strict_types=1);

namespace Tests\Feature\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\GetVitalsTool;
use App\Models\User;
use App\Models\VitalReading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GetVitalsToolTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_latest_resting_hr_latest_bp_and_daily_summaries_for_the_user(): void
    {
        $user = User::factory()->create();

        VitalReading::factory()->for($user)->create(['primary_value' => 55, 'measured_at' => now()->subDays(3)]);
        VitalReading::factory()->for($user)->create(['primary_value' => 51, 'measured_at' => now()->subDay()]);
        VitalReading::factory()->for($user)->bloodPressure()->create(['primary_value' => 118, 'secondary_value' => 76, 'measured_at' => now()->subDays(2)]);
        VitalReading::factory()->for($user)->dailyHeartRateSummary()->create(['primary_value' => 68, 'measured_at' => now()->subDay()]);

        $payload = json_decode((new GetVitalsTool($user))()->handle(), true, 512, JSON_THROW_ON_ERROR);

        // Latest resting HR is the most recent of the two.
        $this->assertSame(51, $payload['latest_resting_heart_rate_bpm']);
        $this->assertSame(118, $payload['latest_blood_pressure']['systolic']);
        $this->assertSame(76, $payload['latest_blood_pressure']['diastolic']);
        $this->assertCount(1, $payload['daily_heart_rate_summaries']);
        $this->assertSame(68, $payload['daily_heart_rate_summaries'][0]['avg_bpm']);
    }

    #[Test]
    public function it_reports_nulls_when_the_user_has_no_vitals(): void
    {
        $payload = json_decode((new GetVitalsTool(User::factory()->create()))()->handle(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertNull($payload['latest_resting_heart_rate_bpm']);
        $this->assertNull($payload['latest_blood_pressure']);
        $this->assertSame([], $payload['daily_heart_rate_summaries']);
    }
}
