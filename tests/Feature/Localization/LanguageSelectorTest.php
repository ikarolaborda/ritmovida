<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LanguageSelectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests render the full web layout (which pulls @vite); CI does not build assets, so
        // stub Vite to assert the middleware/locale behavior rather than the bundled manifest.
        $this->withoutVite();
    }

    #[Test]
    public function guests_can_choose_a_supported_language_and_keep_it_on_registration(): void
    {
        $this->get(route('login', ['lang' => 'nl_BE']))
            ->assertOk()->assertSee('lang="nl-BE"', false)->assertSessionHas('guest_locale', 'nl_BE');

        $this->get(route('register', ['lang' => 'unknown']))
            ->assertOk()->assertSee('lang="nl-BE"', false)->assertSessionHas('guest_locale', 'nl_BE');

        Volt::test('auth.register')
            ->set('name', 'Example')
            ->set('email', 'example@example.test')
            ->set('password', 'test-password')
            ->set('password_confirmation', 'test-password')
            ->call('register')
            ->assertRedirect(route('dashboard'));

        $this->assertSame('nl_BE', auth()->user()->locale);
        $this->assertNotNull(auth()->user()->password_set_at);
    }

    #[Test]
    public function saved_language_takes_priority_over_guest_selection(): void
    {
        $this->withSession(['guest_locale' => 'nl_BE'])
            ->actingAs(User::factory()->create(['locale' => 'pt_BR']))
            ->get(route('dashboard', ['lang' => 'en']))
            ->assertOk()->assertSee('lang="pt-BR"', false);
    }

    #[Test]
    public function the_web_app_renders_in_the_users_chosen_locale(): void
    {
        $english = User::factory()->create(['locale' => 'en']);
        $this->actingAs($english)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Language')
            ->assertDontSee('Idioma');

        $portuguese = User::factory()->create(['locale' => 'pt_BR']);
        $this->actingAs($portuguese)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Idioma');
    }

    #[Test]
    public function an_unsupported_or_missing_locale_falls_through_safely(): void
    {
        // Null and a stale unsupported value must never crash or be applied — the page still renders.
        $this->actingAs(User::factory()->create(['locale' => null]))
            ->get(route('profile.edit'))->assertOk();

        $this->actingAs(User::factory()->create(['locale' => 'zz']))
            ->get(route('profile.edit'))->assertOk();
    }

    #[Test]
    public function the_language_selector_persists_the_choice_and_redirects(): void
    {
        $user = User::factory()->create(['locale' => null]);
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('locale', 'en')
            ->call('updateLocale')
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('en', $user->fresh()->locale);
    }

    #[Test]
    public function the_language_selector_rejects_an_unsupported_locale(): void
    {
        $user = User::factory()->create(['locale' => null]);
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('locale', 'zz')
            ->call('updateLocale')
            ->assertHasErrors('locale');

        $this->assertNull($user->fresh()->locale);
    }

    #[Test]
    public function the_me_endpoint_returns_the_user_locale(): void
    {
        Sanctum::actingAs(User::factory()->create(['locale' => 'en']));

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.locale', 'en');
    }

    #[Test]
    public function the_profile_update_endpoint_sets_a_supported_locale(): void
    {
        $user = User::factory()->create(['locale' => null]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['locale' => 'en'])->assertOk();

        $this->assertSame('en', $user->fresh()->locale);
    }

    #[Test]
    public function the_profile_update_endpoint_rejects_an_unsupported_locale(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/profile', ['locale' => 'zz'])->assertStatus(422);
    }

    #[Test]
    public function omitting_locale_on_profile_update_leaves_it_unchanged(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['height_cm' => 180])->assertOk();

        $this->assertSame('en', $user->fresh()->locale);
    }
}
