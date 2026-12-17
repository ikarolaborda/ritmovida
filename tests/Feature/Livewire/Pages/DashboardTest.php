<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Enums\GoalStatusEnum;
use App\Models\Goal;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_latest_weight_and_active_goal_count(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        ScaleReading::factory()->for($user)->create([
            'weight_g' => 70_500,
            'measured_at' => now()->subDay(),
        ]);
        ScaleReading::factory()->for($user)->create([
            'weight_g' => 69_900,
            'measured_at' => now(),
        ]);

        Goal::factory()->for($user)->create(['status' => GoalStatusEnum::Active->value]);
        Goal::factory()->for($user)->create(['status' => GoalStatusEnum::Achieved->value]);

        Volt::test('pages.dashboard')
            ->assertSuccessful()
            ->assertSee('69,9 kg')
            ->assertDontSee('70,5 kg')
            ->assertSee('Em andamento');
    }

    #[Test]
    public function it_renders_placeholders_when_no_data_exists(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.dashboard')
            ->assertSuccessful()
            ->assertSee('Nenhuma leitura ainda')
            ->assertSee('Defina uma em Metas');
    }
}
