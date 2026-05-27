<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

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
            ->assertSee('81.5')
            ->assertSee('83.2')
            ->assertSee('85.7');
    }

    #[Test]
    public function it_renders_a_dash_when_no_reading_exists_before_a_cutoff(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.dashboard')->assertSee(__('Weight for reference'));
    }
}
