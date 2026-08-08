<?php

declare(strict_types=1);

namespace Tests\Feature\Therapy;

use App\Actions\Therapy\BookTherapySlot;
use App\Actions\Therapy\CancelTherapyBooking;
use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapyReasonCodeEnum;
use App\Enums\TherapySlotStatusEnum;
use App\Exceptions\TherapyNotEligibleException;
use App\Exceptions\TherapySlotUnavailableException;
use App\Models\Profile;
use App\Models\TherapyBooking;
use App\Models\TherapyGuardianConsent;
use App\Models\TherapySlot;
use App\Models\User;
use App\Services\Therapy\TherapyEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BookTherapySlotTest extends TestCase
{
    use RefreshDatabase;

    private function adult(): User
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create(['dob' => CarbonImmutable::now()->subYears(30)->toDateString()]);

        return $user->refresh();
    }

    private function aged(int $years): User
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create(['dob' => CarbonImmutable::now()->subYears($years)->toDateString()]);

        return $user->refresh();
    }

    private function book(): BookTherapySlot
    {
        return app(BookTherapySlot::class);
    }

    #[Test]
    public function it_pins_the_guardian_consent_a_minors_booking_was_made_under(): void
    {
        $user = $this->aged(16);
        $consent = TherapyGuardianConsent::factory()->for($user)->create();

        $booking = $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $this->assertSame($consent->id, $booking->therapy_guardian_consent_id);
    }

    #[Test]
    public function it_leaves_an_adult_booking_without_a_guardian_consent(): void
    {
        $booking = $this->book()->execute($this->adult(), TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::Other, 'UTC');

        $this->assertNull($booking->therapy_guardian_consent_id);
    }

    /**
     * Revoking blocks the next booking but does not silently cancel a session
     * a young person already has. That is the documented invariant on
     * TherapyGuardianConsent, and it is a decision, not an oversight.
     */
    #[Test]
    public function it_leaves_an_existing_booking_standing_when_consent_is_later_revoked(): void
    {
        $user = $this->aged(17);
        $consent = TherapyGuardianConsent::factory()->for($user)->create();
        $booking = $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $consent->update(['revoked_at' => CarbonImmutable::now()]);

        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $booking->refresh()->status);
        $this->assertSame(1, TherapyGuardianConsent::bookingsUnderRevokedConsent()->count());
    }

    #[Test]
    public function it_blocks_a_new_booking_once_consent_is_revoked(): void
    {
        $user = $this->aged(17);
        $consent = TherapyGuardianConsent::factory()->for($user)->create();
        $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $consent->update(['revoked_at' => CarbonImmutable::now()]);

        $this->expectException(TherapyNotEligibleException::class);

        $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FollowUp, 'UTC');
    }

    /**
     * Consent a booking depends on is evidence. Revoking preserves it;
     * deleting would destroy the record of what was agreed.
     */
    #[Test]
    public function it_refuses_to_delete_a_consent_a_booking_depends_on(): void
    {
        $user = $this->aged(16);
        $consent = TherapyGuardianConsent::factory()->for($user)->create();
        $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $this->expectException(QueryException::class);

        $consent->delete();
    }

    #[Test]
    public function it_books_an_open_slot_and_marks_it_taken(): void
    {
        $user = $this->adult();
        $slot = TherapySlot::factory()->create();

        $booking = $this->book()->execute($user, $slot->id, TherapyReasonCodeEnum::FirstSession, 'America/Sao_Paulo');

        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $booking->status);
        $this->assertSame(TherapyReasonCodeEnum::FirstSession, $booking->reason_code);
        $this->assertSame('America/Sao_Paulo', $booking->client_timezone);
        $this->assertSame(TherapySlotStatusEnum::Booked, $slot->refresh()->status);
    }

    #[Test]
    public function it_records_which_notice_version_the_client_agreed_to(): void
    {
        config(['heartbeat.therapy.notice_version' => '2026-08-09']);

        $booking = $this->book()->execute($this->adult(), TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::Other, 'UTC');

        $this->assertSame('2026-08-09', $booking->notice_version);
        $this->assertNotNull($booking->consented_at);
    }

    /**
     * The whole point of the compare-and-swap: the loser of the race must be
     * rejected, not silently given the same slot.
     */
    #[Test]
    public function it_lets_only_one_of_two_clients_take_the_same_slot(): void
    {
        $first = $this->adult();
        $second = $this->adult();
        $slot = TherapySlot::factory()->create();

        $this->book()->execute($first, $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $this->expectException(TherapySlotUnavailableException::class);

        $this->book()->execute($second, $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');
    }

    #[Test]
    public function it_creates_exactly_one_booking_when_the_same_slot_is_contested(): void
    {
        $slot = TherapySlot::factory()->create();

        foreach ([$this->adult(), $this->adult(), $this->adult()] as $user) {
            try {
                $this->book()->execute($user, $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');
            } catch (TherapySlotUnavailableException) {
                continue;
            }
        }

        $this->assertSame(1, TherapyBooking::query()->where('therapy_slot_id', $slot->id)->count());
    }

    #[Test]
    public function it_returns_the_same_booking_when_the_client_retries_with_the_same_uuid(): void
    {
        $user = $this->adult();
        $slot = TherapySlot::factory()->create();
        $uuid = '11111111-2222-3333-4444-555555555555';

        $first = $this->book()->execute($user, $slot->id, TherapyReasonCodeEnum::FollowUp, 'UTC', $uuid);
        $second = $this->book()->execute($user, $slot->id, TherapyReasonCodeEnum::FollowUp, 'UTC', $uuid);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, TherapyBooking::query()->count());
    }

    #[Test]
    public function it_refuses_a_slot_that_is_already_blocked_by_the_practitioner(): void
    {
        $slot = TherapySlot::factory()->blocked()->create();

        $this->expectException(TherapySlotUnavailableException::class);

        $this->book()->execute($this->adult(), $slot->id, TherapyReasonCodeEnum::Other, 'UTC');
    }

    #[Test]
    public function it_refuses_a_slot_inside_the_booking_lead_time(): void
    {
        config(['heartbeat.therapy.booking_lead_minutes' => 120]);

        $slot = TherapySlot::factory()->create(['starts_at' => CarbonImmutable::now()->addMinutes(30)]);

        $this->expectException(TherapySlotUnavailableException::class);

        $this->book()->execute($this->adult(), $slot->id, TherapyReasonCodeEnum::Other, 'UTC');
    }

    #[Test]
    public function it_refuses_a_client_under_sixteen(): void
    {
        $slot = TherapySlot::factory()->create();

        try {
            $this->book()->execute($this->aged(15), $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');
            $this->fail('A 15 year old was allowed to book.');
        } catch (TherapyNotEligibleException $exception) {
            $this->assertSame(TherapyEligibility::UnderMinimumAge, $exception->eligibility);
        }

        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    /**
     * profiles.dob is nullable, so the gate must fail closed. If an unknown
     * age read as an adult, the age check would be defeated by leaving a
     * field empty.
     */
    #[Test]
    public function it_refuses_a_client_whose_date_of_birth_is_unknown(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create(['dob' => null]);

        try {
            $this->book()->execute($user->refresh(), TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::Other, 'UTC');
            $this->fail('A user with no date of birth was allowed to book.');
        } catch (TherapyNotEligibleException $exception) {
            $this->assertSame(TherapyEligibility::DateOfBirthMissing, $exception->eligibility);
        }
    }

    #[Test]
    public function it_refuses_a_sixteen_year_old_without_a_guardian_consent(): void
    {
        try {
            $this->book()->execute($this->aged(16), TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');
            $this->fail('A 16 year old booked without guardian consent.');
        } catch (TherapyNotEligibleException $exception) {
            $this->assertSame(TherapyEligibility::GuardianConsentRequired, $exception->eligibility);
        }
    }

    #[Test]
    public function it_lets_a_sixteen_year_old_book_once_a_guardian_has_consented(): void
    {
        $user = $this->aged(16);
        TherapyGuardianConsent::factory()->for($user)->create();

        $booking = $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $booking->status);
    }

    #[Test]
    public function it_refuses_a_sixteen_year_old_whose_guardian_consent_was_revoked(): void
    {
        $user = $this->aged(17);
        TherapyGuardianConsent::factory()->for($user)->revoked()->create();

        try {
            $this->book()->execute($user, TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::Other, 'UTC');
            $this->fail('A revoked guardian consent still allowed a booking.');
        } catch (TherapyNotEligibleException $exception) {
            $this->assertSame(TherapyEligibility::GuardianConsentRequired, $exception->eligibility);
        }
    }

    #[Test]
    public function it_does_not_require_guardian_consent_from_an_eighteen_year_old(): void
    {
        $booking = $this->book()->execute($this->aged(18), TherapySlot::factory()->create()->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $booking->status);
    }

    #[Test]
    public function it_returns_the_slot_to_the_pool_when_a_booking_is_cancelled(): void
    {
        $user = $this->adult();
        $slot = TherapySlot::factory()->create();
        $booking = $this->book()->execute($user, $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $cancelled = app(CancelTherapyBooking::class)->execute($booking);

        $this->assertSame(TherapyBookingStatusEnum::CancelledByClient, $cancelled->status);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    #[Test]
    public function it_lets_a_second_client_take_a_slot_that_was_released(): void
    {
        $slot = TherapySlot::factory()->create();
        $booking = $this->book()->execute($this->adult(), $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        app(CancelTherapyBooking::class)->execute($booking);
        $second = $this->book()->execute($this->adult(), $slot->id, TherapyReasonCodeEnum::FirstSession, 'UTC');

        $this->assertSame(TherapyBookingStatusEnum::Confirmed, $second->status);
        $this->assertSame(2, TherapyBooking::query()->where('therapy_slot_id', $slot->id)->count());
    }

    #[Test]
    public function it_treats_cancelling_twice_as_a_no_op(): void
    {
        $slot = TherapySlot::factory()->create();
        $booking = $this->book()->execute($this->adult(), $slot->id, TherapyReasonCodeEnum::Other, 'UTC');

        $first = app(CancelTherapyBooking::class)->execute($booking);
        $second = app(CancelTherapyBooking::class)->execute($first);

        $this->assertSame($first->cancelled_at?->toIso8601String(), $second->cancelled_at?->toIso8601String());
        $this->assertSame(TherapySlotStatusEnum::Open, $slot->refresh()->status);
    }

    /**
     * A client cancelling must not undo a practitioner withdrawing the time.
     */
    #[Test]
    public function it_does_not_reopen_a_slot_the_practitioner_has_blocked(): void
    {
        $slot = TherapySlot::factory()->create();
        $booking = $this->book()->execute($this->adult(), $slot->id, TherapyReasonCodeEnum::Other, 'UTC');

        $slot->update(['status' => TherapySlotStatusEnum::Blocked]);
        app(CancelTherapyBooking::class)->execute($booking);

        $this->assertSame(TherapySlotStatusEnum::Blocked, $slot->refresh()->status);
    }
}
