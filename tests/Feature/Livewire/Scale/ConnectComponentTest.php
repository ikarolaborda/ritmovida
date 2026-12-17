<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Scale;

use App\Enums\ScaleSourceEnum;
use App\Models\Profile;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ConnectComponentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function ingest_persists_a_reading_for_a_valid_payload(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $hex = bin2hex(pack('C13', 0x00, 0x22, 0xEA, 0x07, 0x05, 0x18, 0x0A, 0x1E, 0x00, 0xF4, 0x01, 0x98, 0x3A));

        Volt::test('scale.connect')
            ->call('ingest', $hex, 'AA:BB:CC:DD:EE:FF')
            ->assertSet('status', 'saved')
            ->assertSet('lastError', null)
            ->assertDispatched('scale-reading-ingested');

        $this->assertDatabaseHas('scale_readings', [
            'user_id' => $user->id,
            'weight_g' => 75_000,
            'impedance_ohm' => 500,
            'source' => ScaleSourceEnum::WebBluetooth->value,
            'device_address' => 'AA:BB:CC:DD:EE:FF',
        ]);
    }

    #[Test]
    public function latest_reading_only_displays_the_signed_in_members_selected_measurement(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $time = now();
        $first = ScaleReading::factory()->for($user)->create(['measured_at' => $time, 'weight_g' => 70_000]);
        $second = ScaleReading::factory()->for($user)->create(['measured_at' => $time, 'weight_g' => 72_000]);
        $other = ScaleReading::factory()->for(User::factory())->create(['measured_at' => $time, 'weight_g' => 85_000]);

        Volt::test('scale.connect')
            ->set('lastReadingId', $first->id)
            ->assertSee('70 kg')
            ->set('lastReadingId', $second->id)
            ->assertSee('72 kg')
            ->assertDontSee('70 kg')
            ->set('lastReadingId', $other->id)
            ->assertDontSee('85 kg')
            ->assertDontSee(__('Latest reading'));

        Volt::test('pages.measurements.index')
            ->assertSeeInOrder(['72 kg', '70 kg'])
            ->assertDontSee('85 kg');
    }

    #[Test]
    public function ingest_reports_an_error_for_a_bad_payload(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('scale.connect')
            ->call('ingest', 'deadbeef', null)
            ->assertSet('status', 'error');

        $this->assertDatabaseCount('scale_readings', 0);
    }

    #[Test]
    public function it_nudges_when_the_profile_is_incomplete(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('scale.connect')->assertSee(route('profile.edit'));
    }

    #[Test]
    public function it_hides_the_nudge_when_the_profile_is_complete(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create();
        $this->actingAs($user);

        Volt::test('scale.connect')->assertDontSee(route('profile.edit'));
    }
}
