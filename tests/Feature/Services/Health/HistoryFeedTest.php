<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Health;

use App\Models\DailyLog;
use App\Models\Meal;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use App\Services\Health\HistoryFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HistoryFeedTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_merges_all_sources_newest_first_within_the_window(): void
    {
        $user = User::factory()->create();

        ScaleReading::factory()->for($user)->create(['weight_g' => 80_000, 'measured_at' => now()->subDay()]);
        Meal::factory()->for($user)->create(['logged_at' => now()->subHours(2)]);
        Workout::factory()->for($user)->create(['started_at' => now()->subHours(5)]);
        DailyLog::factory()->for($user)->create(['logged_on' => today(), 'steps' => 5000]);

        // Outside a 30-day window — must be excluded.
        ScaleReading::factory()->for($user)->create(['weight_g' => 90_000, 'measured_at' => now()->subDays(100)]);

        $items = app(HistoryFeed::class)->forUser($user, now()->subDays(30)->startOfDay());

        $this->assertCount(4, $items);
        $this->assertSame(['daily_log', 'meal', 'measurement', 'workout'], collect($items)->pluck('kind')->sort()->values()->all());

        // Newest first by sort_key.
        $keys = array_column($items, 'sort_key');
        $sorted = $keys;
        rsort($sorted);
        $this->assertSame($sorted, $keys);
    }

    #[Test]
    public function it_returns_all_history_when_no_window_is_given(): void
    {
        $user = User::factory()->create();
        ScaleReading::factory()->for($user)->create(['weight_g' => 90_000, 'measured_at' => now()->subDays(200)]);

        $this->assertCount(1, app(HistoryFeed::class)->forUser($user, null));
    }

    #[Test]
    public function it_scopes_to_the_given_user(): void
    {
        $user = User::factory()->create();
        ScaleReading::factory()->for(User::factory())->create(['weight_g' => 80_000, 'measured_at' => now()]);

        $this->assertCount(0, app(HistoryFeed::class)->forUser($user, null));
    }
}
