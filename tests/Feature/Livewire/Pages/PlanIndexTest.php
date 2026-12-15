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
    public function the_layout_only_initializes_checkout_when_paddle_is_configured(): void
    {
        $this->actingAs(User::factory()->create());
        config(['cashier.client_side_token' => null, 'cashier.seller_id' => null]);

        $this->get(route('plan'))->assertOk()
            ->assertDontSee('cdn.paddle.com')
            ->assertDontSee('Paddle.Initialize');

        config(['cashier.client_side_token' => 'test-client-token']);
        $this->get(route('plan'))->assertOk()
            ->assertSee('cdn.paddle.com')
            ->assertSee('Paddle.Initialize');

        config(['cashier.client_side_token' => null, 'cashier.seller_id' => 1234]);
        $this->get(route('plan'))->assertOk()
            ->assertSee('Paddle.Initialize');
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
    public function the_previously_untranslated_plan_strings_resolve_in_portuguese(): void
    {
        // The screenshot showed these keys falling back to English; assert the pt_BR JSON now
        // resolves them. Tests the translation directly, not the Paddle-config-dependent button render.
        app()->setLocale('pt_BR');

        $this->assertSame('Assinar mensal', __('Subscribe monthly'));
        $this->assertSame('Assinar anual — economize 17%', __('Subscribe yearly — save 17%'));
        $this->assertSame(
            'Seu preço e moeda são exibidos no checkout com base na sua localização.',
            __('Your price and currency are shown at checkout based on your location.'),
        );
    }
}
