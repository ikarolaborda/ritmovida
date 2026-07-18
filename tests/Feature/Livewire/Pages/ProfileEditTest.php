<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\BodyComposition;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ProfileEditTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function saving_the_profile_backfills_blank_readings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 80_000,
            'impedance_ohm' => 500,
        ]);

        Volt::test('pages.profile.edit')
            ->set('name', $user->name)
            ->set('email', $user->email)
            ->set('sex', 'male')
            ->set('dob', '1990-01-01')
            ->set('height_cm', 180)
            ->set('timezone', 'UTC')
            ->call('save')
            ->assertHasNoErrors();

        $composition = BodyComposition::query()->where('scale_reading_id', $reading->id)->firstOrFail();
        $this->assertNotNull($composition->bmi);
        $this->assertNotNull($composition->body_fat_pct);
    }

    #[Test]
    public function a_user_can_enable_diabetes_tracking_with_their_diagnosed_type(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('name', $user->name)
            ->set('email', $user->email)
            ->set('timezone', 'Europe/Lisbon')
            ->set('is_diabetic', true)
            ->set('diabetes_type', 'other')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'is_diabetic' => true,
            'diabetes_type' => 'other',
        ]);
    }

    #[Test]
    public function diabetes_tracking_requires_the_diagnosed_type(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.profile.edit')
            ->set('name', $user->name)
            ->set('email', $user->email)
            ->set('timezone', 'UTC')
            ->set('is_diabetic', true)
            ->set('diabetes_type', null)
            ->call('save')
            ->assertHasErrors(['diabetes_type']);
    }
}
