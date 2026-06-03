@props([
    'entitled' => false,
    'used' => 0,
    'limit' => 0,
    'pool' => 'estimations',
])

{{-- Free-tier AI allowance, shown next to the action it governs. Hidden for entitled users (their
     fair-use cap is generous and not a user-facing limit). Usage-based wording on purpose: while
     enforcement is observe-only it must inform, not imply a hard block. --}}
@unless ($entitled)
    <flux:text class="mt-2 text-xs text-zinc-500">
        {{ $pool === 'coach_messages'
            ? __('Free plan usage this month: :used of :limit AI coach messages.', ['used' => $used, 'limit' => $limit])
            : __('Free plan usage this month: :used of :limit AI estimates.', ['used' => $used, 'limit' => $limit]) }}
    </flux:text>
@endunless
