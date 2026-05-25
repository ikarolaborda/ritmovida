<?php

use Livewire\Volt\Component;

new class extends Component
{
    public function with(): array
    {
        if (! class_exists(\App\Models\Goal::class)) {
            return ['goals' => collect()];
        }

        return [
            'goals' => \App\Models\Goal::query()
                ->where('user_id', auth()->id())
                ->orderByDesc('starts_on')
                ->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex items-end justify-between">
        <div>
            <flux:heading size="xl">{{ __('Goals') }}</flux:heading>
            <flux:text>{{ __('Targets the coach will optimize for.') }}</flux:text>
        </div>
    </header>

    @if ($goals->isEmpty())
        <flux:card>
            <flux:text class="text-sm text-zinc-500">{{ __('No goals yet. Define one and the coach will tailor recommendations around it.') }}</flux:text>
        </flux:card>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Type') }}</flux:table.column>
                <flux:table.column>{{ __('Target') }}</flux:table.column>
                <flux:table.column>{{ __('Period') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($goals as $goal)
                    <flux:table.row :key="$goal->id">
                        <flux:table.cell>{{ $goal->type->value }}</flux:table.cell>
                        <flux:table.cell>{{ $goal->target_value }}</flux:table.cell>
                        <flux:table.cell>{{ $goal->period->value }}</flux:table.cell>
                        <flux:table.cell>{{ $goal->status->value }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
