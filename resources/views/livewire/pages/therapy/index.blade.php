<?php

use App\Actions\Therapy\BookTherapySlot;
use App\Actions\Therapy\CancelTherapyBooking;
use App\Enums\TherapyReasonCodeEnum;
use App\Exceptions\TherapyNotEligibleException;
use App\Exceptions\TherapySlotUnavailableException;
use App\Models\TherapyBooking;
use App\Models\TherapySlot;
use App\Services\Therapy\TherapyEligibility;
use App\Services\Therapy\TherapyEligibilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public ?int $selectedSlotId = null;

    public string $reasonCode = 'first_session';

    public bool $consentAccepted = false;

    #[Computed]
    public function eligibility(): TherapyEligibility
    {
        return app(TherapyEligibilityService::class)->for(auth()->user());
    }

    /**
     * @return Collection<int, TherapySlot>
     */
    #[Computed]
    public function availableSlots(): Collection
    {
        if (! $this->eligibility()->allowsBooking()) {
            return collect();
        }

        $leadMinutes = (int) config('heartbeat.therapy.booking_lead_minutes', 120);

        return TherapySlot::query()
            ->bookable(CarbonImmutable::now()->addMinutes($leadMinutes))
            ->limit(30)
            ->get();
    }

    /**
     * @return Collection<int, TherapyBooking>
     */
    #[Computed]
    public function bookings(): Collection
    {
        return TherapyBooking::query()
            ->where('user_id', auth()->id())
            ->with('slot')
            ->orderByDesc('booked_at')
            ->limit(20)
            ->get();
    }

    public function book(): void
    {
        $this->validate([
            'selectedSlotId' => ['required', 'integer'],
            'reasonCode' => ['required', 'in:first_session,follow_up,other'],
            'consentAccepted' => ['accepted'],
        ]);

        try {
            app(BookTherapySlot::class)->execute(
                auth()->user(),
                (int) $this->selectedSlotId,
                TherapyReasonCodeEnum::from($this->reasonCode),
                $this->clientTimezone(),
            );
        } catch (TherapyNotEligibleException $exception) {
            $this->addError('selectedSlotId', $exception->eligibility->label());

            return;
        } catch (TherapySlotUnavailableException) {
            /*
             * Two people staring at the same list will both click. Losing that
             * race is normal, not an error page: drop the stale selection,
             * recompute availability and say plainly what happened.
             */
            unset($this->availableSlots);
            $this->selectedSlotId = null;
            $this->addError('selectedSlotId', __('That time was just taken. Please choose another.'));

            return;
        }

        $this->reset(['selectedSlotId', 'consentAccepted']);
        unset($this->availableSlots, $this->bookings);

        session()->flash('status', __('Your session is booked.'));
    }

    public function cancel(int $bookingId): void
    {
        $booking = TherapyBooking::query()
            ->where('user_id', auth()->id())
            ->findOrFail($bookingId);

        app(CancelTherapyBooking::class)->execute($booking);

        unset($this->availableSlots, $this->bookings);

        session()->flash('status', __('Your session was cancelled.'));
    }

    /*
     * The zone the client is reading the times in. profiles.timezone is the
     * user's own setting; the app default is only a fallback so a booking
     * always records SOME zone rather than a null that later disputes cannot
     * resolve.
     */
    private function clientTimezone(): string
    {
        return auth()->user()->profile?->timezone
            ?? (string) config('heartbeat.timezone', 'UTC');
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">{{ __('Counselling sessions') }}</flux:heading>
        <flux:subheading>{{ __('Book a one-to-one session with our practitioner.') }}</flux:subheading>
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    {{--
        Booking is logistics only. The product does not triage, assess risk or
        provide care, and it must never read as though it does, so it says
        plainly where to go when someone needs help now.
    --}}
    <flux:callout variant="warning">
        {{ __('This is for booking an appointment only. If you need help right now, contact your local emergency service.') }}
    </flux:callout>

    @if (! $this->eligibility()->allowsBooking())
        <flux:callout variant="danger">{{ $this->eligibility()->label() }}</flux:callout>
    @else
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Choose a time') }}</flux:heading>

            @if ($this->availableSlots()->isEmpty())
                <flux:text>{{ __('There are no times available right now. Please check back soon.') }}</flux:text>
            @else
                <flux:radio.group wire:model="selectedSlotId" :label="__('Available times')">
                    @foreach ($this->availableSlots() as $slot)
                        <flux:radio
                            :value="$slot->id"
                            :label="$slot->starts_at->timezone($slot->practitioner_timezone)->translatedFormat('D j M Y, H:i')" />
                    @endforeach
                </flux:radio.group>

                <flux:select wire:model="reasonCode" :label="__('What is this session about?')">
                    @foreach (TherapyReasonCodeEnum::cases() as $reason)
                        <flux:select.option value="{{ $reason->value }}">{{ $reason->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:checkbox
                    wire:model="consentAccepted"
                    :label="__('I agree that my name and the time I chose are shared with the practitioner for this appointment.')" />

                <flux:error name="selectedSlotId" />
                <flux:error name="consentAccepted" />

                <flux:button wire:click="book" variant="primary">{{ __('Book this session') }}</flux:button>
            @endif
        </flux:card>
    @endif

    <flux:card class="space-y-4">
        <flux:heading size="lg">{{ __('Your sessions') }}</flux:heading>

        @forelse ($this->bookings() as $booking)
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:text class="font-medium">
                        {{ $booking->slot->starts_at->timezone($booking->client_timezone)->translatedFormat('D j M Y, H:i') }}
                    </flux:text>
                    <flux:text variant="subtle">{{ $booking->status->label() }}</flux:text>
                </div>

                @unless ($booking->status->isCancelled())
                    <flux:button wire:click="cancel({{ $booking->id }})" variant="subtle" size="sm">
                        {{ __('Cancel') }}
                    </flux:button>
                @endunless
            </div>
        @empty
            <flux:text>{{ __('You have not booked a session yet.') }}</flux:text>
        @endforelse
    </flux:card>
</div>
