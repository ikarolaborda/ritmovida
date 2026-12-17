<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_protects_existing_email_accounts_even_without_a_password_timestamp(): void
    {
        $this->actingAs(User::factory()->create(['apple_user_id' => null, 'password_set_at' => null]));

        Volt::test('pages.profile.edit')
            ->set('password', 'another-password-123')
            ->set('password_confirmation', 'another-password-123')
            ->call('updatePassword')
            ->assertHasErrors('current_password');
    }

    #[Test]
    public function it_lets_an_apple_user_set_a_first_password_without_a_current_one(): void
    {
        $user = User::factory()->create([
            'email' => 'real@example.com',
            'apple_user_id' => 'sub-1',
            'password_set_at' => null,
        ]);
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertTrue($user->hasChosenPassword());
        $this->assertTrue(Auth::validate(['email' => 'real@example.com', 'password' => 'new-password-123']));
    }

    #[Test]
    public function it_requires_the_current_password_to_change_an_existing_one(): void
    {
        $user = User::factory()->create(['password' => 'current-pass', 'password_set_at' => now()]);
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('password', 'another-password-123')
            ->set('password_confirmation', 'another-password-123')
            ->call('updatePassword')
            ->assertHasErrors('current_password');

        Volt::test('pages.profile.edit')
            ->set('current_password', 'current-pass')
            ->set('password', 'another-password-123')
            ->set('password_confirmation', 'another-password-123')
            ->call('updatePassword')
            ->assertHasNoErrors();
    }

    #[Test]
    public function it_blocks_setting_a_password_for_a_synthetic_email_account(): void
    {
        $user = User::factory()->create([
            'email' => 'sub-2'.User::SYNTHETIC_APPLE_EMAIL_SUFFIX,
            'apple_user_id' => 'sub-2',
            'password_set_at' => null,
        ]);
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('updatePassword')
            ->assertHasErrors('password');

        $this->assertFalse($user->refresh()->hasChosenPassword());
    }
}
