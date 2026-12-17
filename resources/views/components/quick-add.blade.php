@props(['mobile' => false])

<flux:dropdown :position="$mobile ? 'top' : 'bottom'" align="end">
    <button type="button" class="rv-add" data-testid="quick-add" aria-label="{{ __('Quick add') }}">
        <flux:icon.plus class="{{ $mobile ? 'size-6' : 'size-5' }}" />
        @unless ($mobile)
            {{ __('Quick add') }}
        @endunless
    </button>
    <flux:menu>
        <flux:menu.item icon="cake" :href="route('meals.index', ['add' => 1])" wire:navigate>{{ __('Log meal') }}</flux:menu.item>
        <flux:menu.item icon="bolt" :href="route('workouts.index', ['add' => 1])" wire:navigate>{{ __('Log workout') }}</flux:menu.item>
        <flux:menu.item icon="flag" :href="route('goals.index', ['add' => 1])" wire:navigate>{{ __('Add goal') }}</flux:menu.item>
        <flux:menu.item icon="scale" :href="route('measurements.index', ['add' => 1])" wire:navigate>{{ __('Measurements') }}</flux:menu.item>
    </flux:menu>
</flux:dropdown>
