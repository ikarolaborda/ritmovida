<?php

use Livewire\Volt\Component;

new class extends Component {}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Health Coach') }}</flux:heading>
        <flux:text>{{ __('Ask anything about your trends, diet, or training.') }}</flux:text>
    </header>

    <livewire:coach.chat />
</div>
