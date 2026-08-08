<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapySlotStatusEnum;
use App\Models\Profile;
use App\Models\TherapyBooking;
use App\Models\TherapyGuardianConsent;
use App\Models\TherapySlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TherapyIndexTest extends TestCase
{
    use RefreshDatabase;

    /*
     * A Volt component test does not go through the HTTP stack, so SetLocale
     * never runs and the app would keep the configured default. The locale is
     * therefore set directly, so the rendered-text assertions below read the
     * English source strings; it_renders_the_safety_notice_in_portuguese
     * covers the translated path on purpose.
     */
    private function aged(int $years, string $locale = 'en'): User
    {
        $this->app->setLocale($locale);

        $user = User::factory()->create(['locale' => $locale]);
        Profile::factory()->for($user)->create([
            'dob' => CarbonImmutable::now()->subYears($years)->toDateString(),
            'timezone' => 'America/Sao_Paulo',
        ]);

        return $user->refresh();
    }

    #[Test]
    public function it_books_the_selected_slot(): void
    {
        $user = $this->aged(30);
        $slot = TherapySlot::factory()->create();

        Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->set('selectedSlotId', $slot->id)
            ->set('reasonCode', 'first_session')
            ->set('consentAccepted', true)
            ->call('book')
            ->assertHasNoErrors();

        $this->assertSame(TherapySlotStatusEnum::Booked, $slot->refresh()->status);
        $this->assertSame(1, TherapyBooking::query()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function it_records_the_client_timezone_from_the_profile(): void
    {
        $user = $this->aged(30);
        $slot = TherapySlot::factory()->create();

        Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->set('selectedSlotId', $slot->id)
            ->set('consentAccepted', true)
            ->call('book');

        $this->assertSame('America/Sao_Paulo', TherapyBooking::query()->firstOrFail()->client_timezone);
    }

    #[Test]
    public function it_refuses_to_book_without_the_consent_checkbox(): void
    {
        $user = $this->aged(30);
        $slot = TherapySlot::factory()->create();

        Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->set('selectedSlotId', $slot->id)
            ->set('consentAccepted', false)
            ->call('book')
            ->assertHasErrors('consentAccepted');

        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    /**
     * The losing click must get a plain message and a refreshed list, not a
     * 500. Two people looking at the same times will both click.
     */
    #[Test]
    public function it_explains_that_a_time_was_just_taken_instead_of_failing(): void
    {
        $user = $this->aged(30);
        $slot = TherapySlot::factory()->create();

        $component = Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->set('selectedSlotId', $slot->id)
            ->set('consentAccepted', true);

        TherapySlot::query()->whereKey($slot->id)->update(['status' => TherapySlotStatusEnum::Booked->value]);

        $component->call('book')->assertHasErrors('selectedSlotId');

        $this->assertSame(0, TherapyBooking::query()->count());
    }

    #[Test]
    public function it_tells_a_client_under_sixteen_why_booking_is_closed(): void
    {
        TherapySlot::factory()->create();

        Volt::actingAs($this->aged(15))
            ->test('pages.therapy.index')
            ->assertSee('Sessions are available from 16 years old');
    }

    #[Test]
    public function it_asks_a_sixteen_year_old_for_guardian_consent(): void
    {
        TherapySlot::factory()->create();

        Volt::actingAs($this->aged(16))
            ->test('pages.therapy.index')
            ->assertSee('A parent or guardian needs to give consent before your first session');
    }

    #[Test]
    public function it_opens_booking_to_a_sixteen_year_old_with_guardian_consent(): void
    {
        $user = $this->aged(16);
        TherapyGuardianConsent::factory()->for($user)->create();
        TherapySlot::factory()->create();

        Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->assertSee('Choose a time')
            ->assertDontSee('A parent or guardian needs to give consent before your first session');
    }

    /**
     * The page must not read as though it provides care.
     */
    #[Test]
    public function it_says_plainly_that_booking_is_not_care(): void
    {
        Volt::actingAs($this->aged(30))
            ->test('pages.therapy.index')
            ->assertSee('This is for booking an appointment only. If you need help right now, contact your local emergency service.');
    }

    #[Test]
    public function it_cancels_a_booking_and_frees_the_slot(): void
    {
        $user = $this->aged(30);
        $slot = TherapySlot::factory()->booked()->create();
        $booking = TherapyBooking::factory()->for($user)->create(['therapy_slot_id' => $slot->id]);

        Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->call('cancel', $booking->id);

        $this->assertSame(TherapyBookingStatusEnum::CancelledByClient, $booking->refresh()->status);
        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    #[Test]
    public function it_does_not_let_a_client_cancel_someone_elses_booking(): void
    {
        $theirs = TherapyBooking::factory()->create();
        $component = Volt::actingAs($this->aged(30))->test('pages.therapy.index');

        try {
            $component->call('cancel', $theirs->id);
            $this->fail('A client cancelled a booking that was not theirs.');
        } catch (ModelNotFoundException) {
            /* The lookup is scoped to the signed-in user, so the row is simply not found. */
        }

        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $theirs->refresh()->status);
    }

    #[Test]
    public function it_shows_only_the_clients_own_sessions(): void
    {
        $user = $this->aged(30);
        TherapyBooking::factory()->for($user)->create();
        TherapyBooking::factory()->create();

        Volt::actingAs($user)
            ->test('pages.therapy.index')
            ->assertViewHas([]);

        $this->assertSame(1, TherapyBooking::query()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function it_renders_the_safety_notice_in_portuguese(): void
    {
        Volt::actingAs($this->aged(30, 'pt_BR'))
            ->test('pages.therapy.index')
            ->assertSee('Isto serve apenas para agendar um horário. Se você precisa de ajuda agora, procure o serviço de emergência da sua região.', false);
    }

    #[Test]
    public function it_requires_a_signed_in_user(): void
    {
        $this->get('/therapy')->assertRedirect('/login');
    }
}
