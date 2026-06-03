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

    protected function setUp(): void
    {
        parent::setUp();

        // The pending-state cases render the full page (layout + @vite) over HTTP; CI does not build
        // front-end assets, so stub Vite to avoid a manifest-not-found 500.
        $this->withoutVite();
    }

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

    #[Test]
    public function it_shows_a_pending_state_and_hides_subscribe_buttons_after_returning_from_checkout(): void
    {
        config(['heartbeat.subscriptions.paddle.prices' => ['monthly' => 'pri_test']]);
        $this->actingAs(User::factory()->create());

        $this->get(route('plan', ['checkout' => 'pending']))
            ->assertOk()
            ->assertSee(__('Finalizing your subscription'))
            ->assertDontSee(__('Subscribe monthly'));
    }

    #[Test]
    public function it_does_not_show_the_pending_state_without_the_checkout_marker(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('plan'))
            ->assertOk()
            ->assertSee(__('Free'))
            ->assertDontSee(__('Finalizing your subscription'));
    }

    #[Test]
    public function it_ignores_a_stale_pending_marker_for_an_already_entitled_user(): void
    {
        $this->actingAs(User::factory()->create(['subscription_comped_at' => now()]));

        $this->get(route('plan', ['checkout' => 'pending']))
            ->assertOk()
            ->assertSee(__('Pro'))
            ->assertDontSee(__('Finalizing your subscription'));
    }

    #[Test]
    public function it_translates_the_subscribe_copy_to_portuguese(): void
    {
        config(['heartbeat.subscriptions.paddle.prices' => ['monthly' => 'pri_test', 'yearly' => 'pri_test_y']]);
        $this->actingAs(User::factory()->create(['locale' => 'pt_BR']));

        $this->get(route('plan'))
            ->assertOk()
            ->assertSee('Assinar mensal')
            ->assertSee('Assinar anual — economize 17%')
            ->assertDontSee('Subscribe monthly');
    }
}
