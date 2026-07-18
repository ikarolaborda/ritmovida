<?php

declare(strict_types=1);

namespace Tests\Feature\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\GetBloodGlucoseReadingsTool;
use App\Models\BloodGlucoseReading;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GetBloodGlucoseReadingsToolTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_only_the_users_readings_and_groups_comparable_contexts(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'is_diabetic' => true,
            'diabetes_type' => 'type_2',
        ]);

        BloodGlucoseReading::factory()->count(2)->for($user)->morning()->sequence(
            ['value_mg_dl' => 90, 'recorded_date' => today()],
            ['value_mg_dl' => 110, 'recorded_date' => today()->subDay(), 'measured_at' => now()->subDay()],
        )->create();
        BloodGlucoseReading::factory()->for(User::factory()->create())->evening()->create(['value_mg_dl' => 300]);

        $payload = json_decode(
            (new GetBloodGlucoseReadingsTool($user))()->handle(30),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('type_2', $payload['profile']['diabetes_type']);
        $this->assertCount(2, $payload['readings']);
        $this->assertSame(100, $payload['comparable_group_summaries'][0]['average_mg_dl']);
        $this->assertStringContainsString('not a replacement', $payload['monitoring_scope']);
    }

    #[Test]
    public function it_reports_low_readings_without_computing_medication_advice(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create([
            'is_diabetic' => true,
            'diabetes_type' => 'type_1',
        ]);
        BloodGlucoseReading::factory()->for($user)->morning()->create(['value_mg_dl' => 62]);

        $payload = json_decode((new GetBloodGlucoseReadingsTool($user))()->handle(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $payload['low_readings_count']);
        $this->assertArrayNotHasKey('insulin_adjustment', $payload);
    }
}
