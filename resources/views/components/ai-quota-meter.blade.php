@props([
    'entitled' => false,
    'used' => 0,
    'limit' => 0,
    'pool' => 'estimations',
    'compact' => false,
])

{{-- Show usage rather than a hard block while quotas are in observe-only mode.
     Paid fair-use caps are internal and not meant to appear alongside the input. --}}
@unless ($entitled)
    <div {{ $attributes->class('mt-3 space-y-2') }}>
        @if ($compact)
            <div class="flex items-center justify-between gap-3 text-sm font-medium" aria-hidden="true">
                <span>{{ match ($pool) {
                    'coach_messages' => __('Coach'),
                    'energy_insight' => __('Energy balance'),
                    default => __('Meals').' / '.__('Workouts'),
                } }}</span>
                <span class="shrink-0 tabular-nums">{{ $used }} <span class="font-normal text-(--rv-muted)">/ {{ $limit }}</span></span>
            </div>
        @endif
        <p @class(['sr-only' => $compact, 'text-xs text-(--rv-muted) tabular-nums' => ! $compact])>
            {{ match ($pool) {
                'coach_messages' => __('Free plan usage this month: :used of :limit AI coach messages.', ['used' => $used, 'limit' => $limit]),
                'energy_insight' => __('Free plan usage this month: :used of :limit energy insights.', ['used' => $used, 'limit' => $limit]),
                default => __('Free plan usage this month: :used of :limit AI estimates.', ['used' => $used, 'limit' => $limit]),
            } }}
        </p>
        @if ($limit > 0)
            <flux:progress :value="min($used, $limit)" :max="$limit" class="h-1 [--color-accent:#638cdb]" aria-hidden="true" />
        @endif
    </div>
@endunless
