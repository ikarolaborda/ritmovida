<?php

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanState;
use Livewire\Volt\Component;

new class extends Component
{
    public function with(): array
    {
        $user = auth()->user();
        $plan = app(EntitlementService::class)->planState($user);
        $pending = ! $plan->entitled && request('checkout') === 'pending';

        return [
            'plan' => $plan,
            'sourceLabel' => $this->sourceLabel($plan),
            // No checkout buttons while a purchase is finalizing — avoids a second purchase.
            'checkouts' => ($plan->entitled || $pending) ? [] : $this->checkouts($user),
            'pending' => $pending,
        ];
    }

    /**
     * Overlay-checkout handles for each configured Paddle price, keyed by cadence. Built only for a
     * user who is not already entitled. `subscribe()` here is local — it just assembles the Paddle.js
     * items (rendered as `data-items`), with no API/customer call on render — so building it per page
     * view is cheap. Empty when no prices are configured or the billing layer raises, so the page
     * degrades to "no paywall yet" instead of erroring during the rollout; failures are reported so a
     * real misconfiguration is still visible in logs rather than silently swallowed.
     *
     * @return array<string, \Laravel\Paddle\Checkout>
     */
    private function checkouts(User $user): array
    {
        $checkouts = [];

        foreach ((array) config('heartbeat.subscriptions.paddle.prices') as $cadence => $priceId) {
            try {
                $checkouts[$cadence] = $user->subscribe($priceId)->returnTo(route('plan', ['checkout' => 'pending']));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $checkouts;
    }

    /**
     * A human label for where an active entitlement comes from. Free users have no source.
     */
    private function sourceLabel(PlanState $plan): ?string
    {
        return match ($plan->source) {
            'comp' => __('Complimentary access'),
            'apple' => __('App Store subscription'),
            'paddle' => __('Web subscription'),
            default => null,
        };
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Plan') }}</flux:heading>
        <flux:text>{{ __('Your current plan and what it unlocks.') }}</flux:text>
    </header>

    <flux:card class="space-y-4">
        <div class="flex items-center justify-between">
            <flux:subheading>{{ __('Current plan') }}</flux:subheading>
            <flux:badge :color="$plan->entitled ? 'lime' : 'zinc'" size="lg">
                {{ $plan->entitled ? __('Pro') : __('Free') }}
            </flux:badge>
        </div>

        @if ($plan->entitled)
            <flux:text>
                {{ __('You have full access to the AI features (coaching chat, meal and workout estimates).') }}
            </flux:text>
            @if ($sourceLabel !== null)
                <flux:text class="text-sm text-zinc-500">{{ __('Granted via: :source', ['source' => $sourceLabel]) }}</flux:text>
            @endif
        @elseif ($pending)
            {{-- Returned from checkout: payment is in, but the Paddle webhook (the sole writer of the
                 subscription) is async, so entitlement may lag the redirect by a moment. --}}
            <flux:callout variant="success" icon="clock">
                <flux:callout.heading>{{ __('Finalizing your subscription') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('Thanks — your payment went through. We are confirming it now; this can take a moment. Refresh this page shortly to see your Pro plan.') }}
                </flux:callout.text>
            </flux:callout>
        @else
            <flux:text>
                {{ __('You are on the free plan. AI features will move to a paid plan — your access continues during the rollout.') }}
            </flux:text>

            @if (! empty($checkouts))
                <div class="flex flex-col gap-3 pt-2 sm:flex-row">
                    @isset($checkouts['monthly'])
                        <x-paddle-button :checkout="$checkouts['monthly']" class="w-full sm:w-auto">
                            {{ __('Subscribe monthly') }}
                        </x-paddle-button>
                    @endisset
                    @isset($checkouts['yearly'])
                        <x-paddle-button :checkout="$checkouts['yearly']" class="w-full sm:w-auto">
                            {{ __('Subscribe yearly — save 17%') }}
                        </x-paddle-button>
                    @endisset
                </div>
                <flux:text class="text-sm text-zinc-500">
                    {{ __('Your price and currency are shown at checkout based on your location.') }}
                </flux:text>
            @endif
        @endif

        @unless ($plan->enforcementActive)
            <flux:text class="text-sm text-zinc-500">
                {{ __('Paid plans are not enforced yet, so everyone keeps full access for now.') }}
            </flux:text>
        @endunless
    </flux:card>
</div>
