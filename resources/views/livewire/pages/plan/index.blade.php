<?php

use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanState;
use Livewire\Volt\Component;

new class extends Component
{
    public function with(): array
    {
        $plan = app(EntitlementService::class)->planState(auth()->user());

        return [
            'plan' => $plan,
            'sourceLabel' => $this->sourceLabel($plan),
        ];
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
        @else
            <flux:text>
                {{ __('You are on the free plan. AI features will move to a paid plan — your access continues during the rollout.') }}
            </flux:text>
        @endif

        @unless ($plan->enforcementActive)
            <flux:text class="text-sm text-zinc-500">
                {{ __('Paid plans are not enforced yet, so everyone keeps full access for now.') }}
            </flux:text>
        @endunless
    </flux:card>
</div>
