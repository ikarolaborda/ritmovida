<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PlanIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_free_plan_for_a_plain_user(): void
    {
        $this->actingAs(User::factory()->create());

        Volt::test('pages.plan.index')
            ->assertSee(__('Free'))
            ->assertSee(__('You are on the free plan. AI features will move to a paid plan — your access continues during the rollout.'))
            ->assertDontSee(__('Complimentary access'));
    }

    #[Test]
    public function it_shows_the_pro_plan_with_source_for_a_comped_user(): void
    {
        $this->actingAs(User::factory()->create(['subscription_comped_at' => now()]));

        Volt::test('pages.plan.index')
            ->assertSee(__('Pro'))
            ->assertSee(__('Complimentary access'));
    }

    #[Test]
    public function it_shows_no_subscribe_button_when_no_paddle_prices_are_configured(): void
    {
        config(['heartbeat.subscriptions.paddle.prices' => []]);
        $this->actingAs(User::factory()->create());

        Volt::test('pages.plan.index')
            ->assertSee(__('Free'))
            ->assertDontSee(__('Subscribe monthly'));
    }
}
