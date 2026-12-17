<?php

use App\Enums\AiFeatureEnum;
use App\Models\User;
use App\Services\Ai\FeatureUsageService;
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

        $usage = [];
        if (! $plan->entitled) {
            $meter = app(FeatureUsageService::class);
            foreach ([AiFeatureEnum::CoachMessage, AiFeatureEnum::MealEstimate, AiFeatureEnum::EnergyInsight] as $feature) {
                $usage[] = [
                    'name' => $feature->pool(),
                    'used' => $meter->countThisPeriod($user, $feature),
                    'limit' => $feature->freeLimit(),
                ];
            }
        }

        return [
            'plan' => $plan,
            'usage' => $usage,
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
        <flux:heading size="xl" level="1">{{ __('Plan') }}</flux:heading>
        <flux:text>{{ __('Your current plan and what it unlocks.') }}</flux:text>
    </header>

    <div class="grid items-start gap-5 lg:grid-cols-2">
        <flux:card class="space-y-5">
            <div class="flex items-center justify-between gap-3">
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Current plan') }}</flux:heading>
                <span class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full bg-(--rv-soft) px-3 py-1.5 text-sm font-semibold">
                    <flux:icon.credit-card class="size-4 text-(--rv-blue)" />
                    {{ $plan->entitled ? __('Pro') : __('Free') }}
                </span>
            </div>

            @if ($plan->entitled)
                <flux:text>
                    {{ __('You have full access to the AI features (coaching chat, meal and workout estimates).') }}
                </flux:text>
                @if ($sourceLabel !== null)
                    <flux:text class="text-sm">{{ __('Granted via: :source', ['source' => $sourceLabel]) }}</flux:text>
                @endif
            @elseif ($pending)
                {{-- Do not offer a second checkout while waiting for the billing webhook. --}}
                <flux:callout variant="success" icon="clock">
                    <flux:callout.heading>{{ __('Finalizing your subscription') }}</flux:callout.heading>
                    <flux:callout.text>
                        {{ __('Thanks — your payment went through. We are confirming it now; this can take a moment. Refresh this page shortly to see your Pro plan.') }}
                    </flux:callout.text>
                </flux:callout>
                <flux:button :href="route('plan', ['checkout' => 'pending'])" icon="arrow-path">{{ __('Refresh') }}</flux:button>
            @else
                <flux:text>
                    {{ __('You are on the free plan. AI features will move to a paid plan — your access continues during the rollout.') }}
                </flux:text>

                @if (! empty($checkouts))
                    <div class="grid gap-3">
                        @isset($checkouts['monthly'])
                            <x-paddle-button :checkout="$checkouts['monthly']" class="rounded-full bg-(--rv-ink) px-4 py-3 text-center text-sm font-medium text-(--rv-paper) hover:opacity-85">
                                {{ __('Subscribe monthly') }}
                            </x-paddle-button>
                        @endisset
                        @isset($checkouts['yearly'])
                            <x-paddle-button :checkout="$checkouts['yearly']" class="rounded-full bg-(--rv-soft) px-4 py-3 text-center text-sm font-medium hover:opacity-85">
                                {{ __('Subscribe yearly — save 17%') }}
                            </x-paddle-button>
                        @endisset
                    </div>
                    <flux:text class="text-sm">
                        {{ __('Your price and currency are shown at checkout based on your location.') }}
                    </flux:text>
                @endif
            @endif

            @unless ($plan->enforcementActive)
                <flux:text class="border-t border-(--rv-hairline) pt-4 text-sm">
                    {{ __('Paid plans are not enforced yet, so everyone keeps full access for now.') }}
                </flux:text>
            @endunless
        </flux:card>

        @if ($plan->entitled)
            <flux:card>
                <flux:heading size="lg" level="2">{{ __('Pro') }}</flux:heading>
                <div class="mt-2 divide-y divide-(--rv-hairline)">
                    @foreach ([
                        ['coach', 'sparkles', __('Coach')],
                        ['meals.index', 'cake', __('Meals')],
                        ['workouts.index', 'bolt', __('Workouts')],
                    ] as [$route, $icon, $label])
                        <a href="{{ route($route) }}" wire:navigate class="flex min-h-14 items-center gap-3 text-sm font-medium hover:underline">
                            <flux:icon :name="$icon" class="size-5 text-(--rv-blue)" />
                            {{ $label }}
                            <flux:icon.arrow-right class="ms-auto size-4" />
                        </a>
                    @endforeach
                </div>
            </flux:card>
        @else
            <flux:card class="space-y-5">
                <flux:heading size="lg" level="2">{{ __('Monthly usage') }}</flux:heading>
                @foreach ($usage as $pool)
                    <x-ai-quota-meter compact :used="$pool['used']" :limit="$pool['limit']" :pool="$pool['name']" />
                @endforeach
            </flux:card>
        @endif
    </div>
</div>
