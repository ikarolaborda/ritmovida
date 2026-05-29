<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\DailyLog;
use App\Models\Meal;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HistoryControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_history_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/history')->assertUnauthorized();
    }

    #[Test]
    public function it_merges_every_source_into_one_timeline_newest_first(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        ScaleReading::factory()->for($user)->create(['measured_at' => now()->subHours(1), 'weight_g' => 80_000]);
        Meal::factory()->for($user)->create(['logged_at' => now()->subHours(2)]);
        Workout::factory()->for($user)->create(['started_at' => now()->subHours(3)]);
        DailyLog::factory()->for($user)->create(['logged_on' => now()->subDays(4)->toDateString()]);

        $response = $this->getJson('/api/v1/history')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.kind', 'measurement')
            ->assertJsonPath('data.1.kind', 'meal')
            ->assertJsonPath('data.2.kind', 'workout')
            ->assertJsonPath('data.3.kind', 'daily_log');

        $first = $response->json('data.0');
        $this->assertSame(['occurred_at', 'kind', 'icon', 'title', 'summary'], array_keys($first));
    }

    #[Test]
    public function it_never_emits_the_internal_sort_key(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        ScaleReading::factory()->for($user)->create(['weight_g' => 80_000]);
        Meal::factory()->for($user)->create();

        $items = $this->getJson('/api/v1/history')->assertOk()->json('data');

        foreach ($items as $item) {
            $this->assertArrayNotHasKey('sort_key', $item);
        }
    }

    #[Test]
    public function it_only_returns_the_authenticated_users_history(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        ScaleReading::factory()->for($other)->create(['weight_g' => 80_000]);
        Meal::factory()->for($other)->create();
        Workout::factory()->for($other)->create();

        $this->getJson('/api/v1/history')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_returns_an_empty_data_array_when_there_is_no_history(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/history')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertExactJson(['data' => []]);
    }

    #[Test]
    public function it_filters_the_timeline_to_the_since_window(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        ScaleReading::factory()->for($user)->create(['measured_at' => now()->subHours(2), 'weight_g' => 80_000]);
        ScaleReading::factory()->for($user)->create(['measured_at' => now()->subDays(60), 'weight_g' => 81_000]);

        $this->getJson('/api/v1/history?since='.urlencode(now()->subDays(7)->toIso8601String()))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'measurement');
    }

    #[Test]
    public function the_since_window_boundary_is_inclusive(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $since = now()->subDays(7)->startOfSecond();
        ScaleReading::factory()->for($user)->create(['measured_at' => $since, 'weight_g' => 80_000]);

        $this->getJson('/api/v1/history?since='.urlencode($since->toIso8601String()))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function it_respects_the_limit(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Meal::factory()->count(3)->for($user)->create();

        $this->getJson('/api/v1/history?limit=2')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function it_rejects_an_invalid_since(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/history?since=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('since');
    }

    #[Test]
    public function it_rejects_an_out_of_range_limit(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/history?limit=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('limit');

        $this->getJson('/api/v1/history?limit=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('limit');
    }
}
