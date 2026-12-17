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

    public function with(): array
    {
        return ['clientTimezone' => $this->clientTimezone()];
    }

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
        if (! $this->eligibility->allowsBooking()) {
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
    <header>
        <flux:heading size="xl" level="1">{{ __('Counselling sessions') }}</flux:heading>
        <flux:text>{{ __('Book a one-to-one session with our practitioner.') }}</flux:text>
    </header>

    @if (session('status') && request()->isMethod('POST'))
        <flux:callout variant="success" role="status">{{ session('status') }}</flux:callout>
    @endif

    {{-- Keep this safety notice visible even when the member is not eligible to book. --}}
    <flux:callout variant="warning" icon="information-circle">
        {{ __('This is for booking an appointment only. If you need help right now, contact your local emergency service.') }}
    </flux:callout>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
        <flux:card class="space-y-5">
            @if (! $this->eligibility->allowsBooking())
                <div class="flex flex-col items-start gap-4">
                    <span class="grid size-11 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                        <flux:icon.calendar-days class="size-5" />
                    </span>
                    <flux:heading level="2" size="lg">{{ $this->eligibility->label() }}</flux:heading>
                    @if ($this->eligibility === TherapyEligibility::DateOfBirthMissing)
                        <flux:button :href="route('profile.edit')" wire:navigate variant="primary" icon:trailing="arrow-right">
                            {{ __('Complete profile') }}
                        </flux:button>
                    @endif
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Choose a time') }}</flux:heading>
                    <span class="flex items-center gap-1.5 rounded-full bg-(--rv-soft) px-3 py-1.5 text-xs">
                        <flux:icon.clock class="size-4 shrink-0 text-(--rv-blue)" />
                        {{ $clientTimezone }}
                    </span>
                </div>

                @if ($this->availableSlots->isEmpty())
                    <flux:error name="selectedSlotId" />
                    <flux:text>{{ __('There are no times available right now. Please check back soon.') }}</flux:text>
                @else
                    <form wire:submit="book" class="space-y-5">
                        <flux:radio.group wire:model="selectedSlotId" variant="cards" :label="__('Available times')" class="grid! max-h-80 gap-2 overflow-y-auto p-1 sm:grid-cols-2">
                            @foreach ($this->availableSlots as $slot)
                                <flux:radio
                                    wire:key="slot-{{ $slot->id }}"
                                    :value="$slot->id"
                                    :label="$slot->starts_at->timezone($clientTimezone)->translatedFormat('D j M Y')"
                                    :description="$slot->starts_at->timezone($clientTimezone)->format('H:i').' – '.$slot->ends_at->timezone($clientTimezone)->format('H:i')"
                                />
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

                        <flux:button type="submit" variant="primary" class="w-full sm:w-auto">{{ __('Book this session') }}</flux:button>
                    </form>
                @endif
            @endif
        </flux:card>

        <flux:card>
            <flux:heading size="lg" level="2">{{ __('Your sessions') }}</flux:heading>
            <div class="mt-3 divide-y divide-(--rv-hairline)">
                @forelse ($this->bookings as $booking)
                    @php($start = $booking->slot->starts_at->timezone($booking->client_timezone))
                    <div wire:key="booking-{{ $booking->id }}" class="flex flex-wrap items-center justify-between gap-3 py-4 last:pb-0">
                        <div class="flex min-w-0 items-center gap-3">
                            <time datetime="{{ $start->toIso8601String() }}" class="flex size-14 shrink-0 flex-col items-center justify-center rounded-2xl bg-(--rv-soft) leading-none">
                                <span class="text-xs font-medium text-(--rv-muted)">{{ $start->translatedFormat('M') }}</span>
                                <span class="text-xl font-semibold tabular-nums">{{ $start->day }}</span>
                            </time>
                            <div class="space-y-1">
                                <p class="text-sm font-semibold">{{ $start->translatedFormat('D j M Y, H:i') }}</p>
                                <p class="text-xs text-(--rv-muted)">{{ $booking->client_timezone }}</p>
                                <flux:badge size="sm" :color="$booking->status->isCancelled() ? 'zinc' : 'blue'">{{ $booking->status->label() }}</flux:badge>
                            </div>
                        </div>
                        @unless ($booking->status->isCancelled())
                            <flux:button wire:click="cancel({{ $booking->id }})" wire:confirm="{{ __('Cancel this session?') }}" size="sm">
                                {{ __('Cancel') }}
                            </flux:button>
                        @endunless
                    </div>
                @empty
                    <div class="flex flex-col items-center gap-3 py-7 text-center">
                        <span class="grid size-12 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                            <flux:icon.calendar class="size-6" />
                        </span>
                        <flux:text>{{ __('You have not booked a session yet.') }}</flux:text>
                    </div>
                @endforelse
            </div>
        </flux:card>
    </div>
</div>
