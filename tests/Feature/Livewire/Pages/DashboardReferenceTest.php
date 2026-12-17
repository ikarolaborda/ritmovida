<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Enums\GoalTypeEnum;
use App\Models\Goal;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DashboardReferenceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_weight_at_or_before_each_reference_cutoff(): void
    {
        $user = User::factory()->create();

        // Each reading sits before its cutoff (start of day N days ago).
        ScaleReading::factory()->for($user)->create(['weight_g' => 81_500, 'measured_at' => now()->subDays(8)]);
        ScaleReading::factory()->for($user)->create(['weight_g' => 83_200, 'measured_at' => now()->subDays(31)]);
        ScaleReading::factory()->for($user)->create(['weight_g' => 85_700, 'measured_at' => now()->subDays(61)]);

        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->assertSee('81,5')
            ->assertSee('83,2')
            ->assertSee('85,7');
    }

    #[Test]
    public function it_explains_how_to_start_without_fabricating_weight_changes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->assertSee(__('Weight for reference'))
            ->assertSee(__('Connect scale'))
            ->assertDontSee(__('No change'));
    }

    #[Test]
    public function the_progress_chart_uses_the_last_measurement_per_day_and_only_this_members_data(): void
    {
        app()->setLocale('en');
        $this->travelTo(today()->setHour(16));
        $user = User::factory()->create();
        $this->actingAs($user);
        Goal::factory()->for($user)->create(['type' => GoalTypeEnum::Weight, 'target_value' => 68.5]);

        ScaleReading::factory()->create(['weight_g' => 90_000, 'measured_at' => now()]);
        foreach ([[8, 9, 73_000], [4, 9, 72_000], [0, 9, 71_000], [0, 13, 72_000]] as [$days, $hour, $grams]) {
            ScaleReading::factory()->for($user)->create([
                'measured_at' => today()->subDays($days)->setHour($hour),
                'weight_g' => $grams,
            ]);
        }

        Volt::test('pages.dashboard')
            ->assertSee('Goal: 68.5 kg')
            ->assertSee('No change')
            ->assertSee('-1 kg')
            ->assertDontSee('90 kg')
            ->assertViewHas('weightSeries', fn (array $points): bool => array_column($points, 'kg') === [73.0, 72.0, 72.0]);
    }
}
