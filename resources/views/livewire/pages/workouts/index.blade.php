<?php

use Livewire\Volt\Component;

new class extends Component {}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Workouts') }}</flux:heading>
        <flux:text>{{ __('Sessions, sets, and perceived effort.') }}</flux:text>
    </header>

    <flux:card>
        <flux:text class="text-sm text-zinc-500">{{ __('Workout logging UI lands in the next iteration. The data model is in place — see the Workouts and Workout Sets tables.') }}</flux:text>
    </flux:card>
</div>
