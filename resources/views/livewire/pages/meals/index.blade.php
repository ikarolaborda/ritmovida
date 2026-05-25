<?php

use Livewire\Volt\Component;

new class extends Component {}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Meals') }}</flux:heading>
        <flux:text>{{ __('Log meals and track macros.') }}</flux:text>
    </header>

    <flux:card>
        <flux:text class="text-sm text-zinc-500">{{ __('Meal logging UI lands in the next iteration. The data model is in place — see the Foods, Meals and Meal Items tables.') }}</flux:text>
    </flux:card>
</div>
