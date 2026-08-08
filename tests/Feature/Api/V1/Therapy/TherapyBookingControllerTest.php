<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Therapy;

use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapyReasonCodeEnum;
use App\Enums\TherapySlotStatusEnum;
use App\Models\Profile;
use App\Models\TherapyBooking;
use App\Models\TherapyGuardianConsent;
use App\Models\TherapySlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TherapyBookingControllerTest extends TestCase
{
    use RefreshDatabase;

    /*
     * The locale is pinned so the message assertions read the English source
     * strings. Without it the app falls back to the configured default and
     * the same response comes back translated.
     */
    private function actingAsAged(int $years): User
    {
        $this->app->setLocale('en');

        $user = User::factory()->create(['locale' => 'en']);
        Profile::factory()->for($user)->create(['dob' => CarbonImmutable::now()->subYears($years)->toDateString()]);

        Sanctum::actingAs($user->refresh());

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TherapySlot $slot, array $overrides = []): array
    {
        return array_merge([
            'therapy_slot_id' => $slot->id,
            'reason_code' => TherapyReasonCodeEnum::FirstSession->value,
            'client_timezone' => 'America/Sao_Paulo',
            'consent_accepted' => true,
        ], $overrides);
    }

    #[Test]
    public function it_books_a_slot_and_returns_the_booking(): void
    {
        $this->actingAsAged(30);
        $slot = TherapySlot::factory()->create();

        $response = $this->postJson('/api/v1/therapy/bookings', $this->payload($slot));

        $response->assertCreated();
        $response->assertJsonPath('data.status', TherapyBookingStatusEnum::Confirmed->value);
        $response->assertJsonPath('data.reason_code', TherapyReasonCodeEnum::FirstSession->value);
        $response->assertJsonPath('data.slot.id', $slot->id);
        $this->assertSame(TherapySlotStatusEnum::Booked, $slot->refresh()->status);
    }

    /**
     * A well-formed request that lost a race is a conflict, not a client
     * error: the right client behaviour is to refresh and retry, and a 422
     * would tell it to fix its input instead.
     */
    #[Test]
    public function it_answers_with_a_conflict_when_the_slot_was_just_taken(): void
    {
        $this->actingAsAged(30);
        $slot = TherapySlot::factory()->booked()->create();

        $response = $this->postJson('/api/v1/therapy/bookings', $this->payload($slot));

        $response->assertStatus(409);
        $response->assertJsonPath('message', 'That time was just taken. Please choose another.');
    }

    #[Test]
    public function it_refuses_to_book_without_an_accepted_consent(): void
    {
        $this->actingAsAged(30);
        $slot = TherapySlot::factory()->create();

        $response = $this->postJson('/api/v1/therapy/bookings', $this->payload($slot, ['consent_accepted' => false]));

        $response->assertJsonValidationErrors('consent_accepted');
        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    #[Test]
    public function it_rejects_a_free_text_reason(): void
    {
        $this->actingAsAged(30);
        $slot = TherapySlot::factory()->create();

        $response = $this->postJson('/api/v1/therapy/bookings', $this->payload($slot, [
            'reason_code' => 'I have been struggling with compulsions since March',
        ]));

        $response->assertJsonValidationErrors('reason_code');
    }

    #[Test]
    public function it_tells_a_sixteen_year_old_why_they_cannot_book_yet(): void
    {
        $this->actingAsAged(16);
        $slot = TherapySlot::factory()->create();

        $response = $this->postJson('/api/v1/therapy/bookings', $this->payload($slot));

        $response->assertForbidden();
        $response->assertJsonPath('reason', 'guardian_consent_required');
        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    #[Test]
    public function it_lists_only_the_authenticated_users_bookings(): void
    {
        $user = $this->actingAsAged(30);
        $mine = TherapyBooking::factory()->for($user)->create();
        $theirs = TherapyBooking::factory()->create();

        $response = $this->getJson('/api/v1/therapy/bookings');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $mine->id);
        $response->assertJsonMissing(['id' => $theirs->id]);
    }

    /**
     * 404 rather than 403, so the API never confirms that somebody else's
     * booking exists.
     */
    #[Test]
    public function it_hides_another_users_booking_behind_a_not_found(): void
    {
        $this->actingAsAged(30);
        $theirs = TherapyBooking::factory()->create();

        $response = $this->deleteJson('/api/v1/therapy/bookings/'.$theirs->id);

        $response->assertNotFound();
        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $theirs->refresh()->status);
    }

    #[Test]
    public function it_cancels_a_booking_and_frees_the_slot(): void
    {
        $user = $this->actingAsAged(30);
        $slot = TherapySlot::factory()->booked()->create();
        $booking = TherapyBooking::factory()->for($user)->create(['therapy_slot_id' => $slot->id]);

        $response = $this->deleteJson('/api/v1/therapy/bookings/'.$booking->id);

        $response->assertOk();
        $response->assertJsonPath('data.status', TherapyBookingStatusEnum::CancelledByClient->value);
        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $slot = TherapySlot::factory()->create();

        $this->postJson('/api/v1/therapy/bookings', $this->payload($slot))->assertUnauthorized();
        $this->getJson('/api/v1/therapy/slots')->assertUnauthorized();
    }

    #[Test]
    public function it_lists_bookable_slots_for_an_eligible_client(): void
    {
        $this->actingAsAged(30);
        $slot = TherapySlot::factory()->create(['starts_at' => CarbonImmutable::now()->addWeek()]);
        TherapySlot::factory()->booked()->create();

        $response = $this->getJson('/api/v1/therapy/slots');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $slot->id);
    }

    /**
     * Showing times to somebody who will be refused at the last step is a
     * worse experience than showing none, and it leaks that the practitioner
     * has availability to a person who cannot use it.
     */
    #[Test]
    public function it_shows_no_slots_to_a_client_who_cannot_book(): void
    {
        $this->actingAsAged(15);
        TherapySlot::factory()->create(['starts_at' => CarbonImmutable::now()->addWeek()]);

        $response = $this->getJson('/api/v1/therapy/slots');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_shows_slots_once_a_guardian_has_consented(): void
    {
        $user = $this->actingAsAged(17);
        TherapyGuardianConsent::factory()->for($user)->create();
        TherapySlot::factory()->create(['starts_at' => CarbonImmutable::now()->addWeek()]);

        $response = $this->getJson('/api/v1/therapy/slots');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
    }

    #[Test]
    public function it_hides_slots_inside_the_booking_lead_time(): void
    {
        config(['heartbeat.therapy.booking_lead_minutes' => 120]);
        $this->actingAsAged(30);
        TherapySlot::factory()->create(['starts_at' => CarbonImmutable::now()->addMinutes(30)]);

        $response = $this->getJson('/api/v1/therapy/slots');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }
}
