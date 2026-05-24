<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new class extends Component
{
    public string $name = '';

    public string $email = '';

    public ?string $sex = null;

    public ?string $dob = null;

    public ?float $height_cm = null;

    public ?string $activity_level = null;

    public ?float $target_weight_kg = null;

    public ?int $target_calories_kcal = null;

    public string $timezone = '';

    public function mount(): void
    {
        $user = auth()->user();
        $profile = $user->profile;

        $this->name = $user->name;
        $this->email = $user->email;
        $this->sex = $profile?->sex?->value;
        $this->dob = optional($profile?->dob)->toDateString();
        $this->height_cm = $profile?->height_cm;
        $this->activity_level = $profile?->activity_level?->value;
        $this->target_weight_kg = $profile?->target_weight_g ? round($profile->target_weight_g / 1000, 2) : null;
        $this->target_calories_kcal = $profile?->target_calories_kcal;
        $this->timezone = $profile?->timezone ?? config('heartbeat.timezone', 'UTC');
    }

    public function save(): void
    {
        $user = auth()->user();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'sex' => ['nullable', Rule::in(['female', 'male', 'other'])],
            'dob' => ['nullable', 'date', 'before:today'],
            'height_cm' => ['nullable', 'numeric', 'between:50,260'],
            'activity_level' => ['nullable', Rule::in(['sedentary', 'light', 'moderate', 'active', 'very_active'])],
            'target_weight_kg' => ['nullable', 'numeric', 'between:20,400'],
            'target_calories_kcal' => ['nullable', 'integer', 'between:800,8000'],
            'timezone' => ['required', 'string', 'timezone'],
        ]);

        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
        ])->save();

        Profile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'sex' => $data['sex'],
                'dob' => $data['dob'],
                'height_cm' => $data['height_cm'],
                'activity_level' => $data['activity_level'],
                'target_weight_g' => $data['target_weight_kg'] !== null ? (int) round($data['target_weight_kg'] * 1000) : null,
                'target_calories_kcal' => $data['target_calories_kcal'],
                'timezone' => $data['timezone'],
            ],
        );

        session()->flash('status', 'Profile updated.');
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">Profile</flux:heading>
        <flux:text>Anchor data the coach uses to tailor recommendations.</flux:text>
    </header>

    <flux:card>
        <form wire:submit="save" class="space-y-5">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="name" label="Name" required />
                <flux:input wire:model="email" label="Email" type="email" required />
                <flux:select wire:model="sex" label="Sex">
                    <flux:select.option value="">—</flux:select.option>
                    <flux:select.option value="female">Female</flux:select.option>
                    <flux:select.option value="male">Male</flux:select.option>
                    <flux:select.option value="other">Other</flux:select.option>
                </flux:select>
                <flux:input wire:model="dob" label="Date of birth" type="date" />
                <flux:input wire:model="height_cm" label="Height (cm)" type="number" step="0.1" />
                <flux:select wire:model="activity_level" label="Activity level">
                    <flux:select.option value="">—</flux:select.option>
                    <flux:select.option value="sedentary">Sedentary</flux:select.option>
                    <flux:select.option value="light">Light</flux:select.option>
                    <flux:select.option value="moderate">Moderate</flux:select.option>
                    <flux:select.option value="active">Active</flux:select.option>
                    <flux:select.option value="very_active">Very active</flux:select.option>
                </flux:select>
                <flux:input wire:model="target_weight_kg" label="Target weight (kg)" type="number" step="0.1" />
                <flux:input wire:model="target_calories_kcal" label="Daily calorie target (kcal)" type="number" />
                <flux:input wire:model="timezone" label="Timezone" placeholder="UTC" />
            </div>

            <flux:button variant="primary" type="submit">Save changes</flux:button>
        </form>
    </flux:card>
</div>
