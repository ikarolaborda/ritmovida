<?php

use App\Actions\Scale\RecalculateBodyComposition;
use App\Enums\DiabetesTypeEnum;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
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

    public bool $is_diabetic = false;

    public ?string $diabetes_type = null;

    public ?float $target_weight_kg = null;

    public ?int $target_calories_kcal = null;

    public string $timezone = '';

    public string $locale = '';

    public function mount(): void
    {
        $user = auth()->user();
        $profile = $user->profile;

        $this->locale = $user->locale ?? config('app.locale');

        $this->name = $user->name;
        $this->email = $user->email;
        $this->sex = $profile?->sex?->value;
        $this->dob = optional($profile?->dob)->toDateString();
        $this->height_cm = $profile?->height_cm;
        $this->activity_level = $profile?->activity_level?->value;
        $this->is_diabetic = $profile?->is_diabetic ?? false;
        $this->diabetes_type = $profile?->diabetes_type?->value;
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
            'is_diabetic' => ['required', 'boolean'],
            'diabetes_type' => [
                Rule::requiredIf($this->is_diabetic),
                'nullable',
                Rule::enum(DiabetesTypeEnum::class),
            ],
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
                'is_diabetic' => $data['is_diabetic'],
                'diabetes_type' => $data['is_diabetic'] ? $data['diabetes_type'] : null,
                'target_weight_g' => $data['target_weight_kg'] !== null ? (int) round($data['target_weight_kg'] * 1000) : null,
                'target_calories_kcal' => $data['target_calories_kcal'],
                'timezone' => $data['timezone'],
            ],
        );

        // Body composition is derived from profile anchors (height, age, sex), so
        // existing readings must be recomputed whenever those change — otherwise a
        // user who weighed in before completing their profile keeps blank metrics.
        $user->load('profile');
        app(RecalculateBodyComposition::class)->forUser($user);

        session()->flash('status', __('Profile updated.'));
    }

    /**
     * Persist the chosen language and redirect (full request) so the SetLocale middleware re-applies
     * it and the page renders in the new locale immediately.
     */
    public function updateLocale(): void
    {
        $data = $this->validate([
            'locale' => ['required', Rule::in(array_keys(config('heartbeat.locales')))],
        ]);

        auth()->user()->forceFill(['locale' => $data['locale']])->save();

        $this->redirect(route('profile.edit'));
    }

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Lets a user set or change their password. Apple-created accounts have only a random bootstrap
     * password (password_set_at null) and need none to set their first; everyone else must confirm
     * their current password. A real (non-synthetic) email is required so email login is usable.
     */
    public function updatePassword(): void
    {
        $user = auth()->user();

        if ($user->hasSyntheticAppleEmail()) {
            $this->addError('password', __('Add a real email and save it before setting a password.'));

            return;
        }

        $rules = ['password' => ['required', 'string', 'confirmed', Password::defaults()]];

        if ($user->hasChosenPassword()) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $this->validate($rules);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_set_at' => now(),
        ])->save();

        $this->reset('current_password', 'password', 'password_confirmation');

        session()->flash('status', __('Password updated.'));
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl" level="1">{{ __('Profile') }}</flux:heading>
        <flux:text>{{ __('Anchor data the coach uses to tailor recommendations.') }}</flux:text>
    </header>

    @if (session('status') && request()->isMethod('POST'))
        <flux:callout variant="success" role="status">{{ session('status') }}</flux:callout>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
        <flux:card class="min-w-0">
            <form wire:submit="save" class="space-y-6">
                <section class="space-y-4">
                    <flux:heading level="2" size="lg" class="rv-card-title flex items-center gap-2">
                        <flux:icon.user-circle class="size-5 text-(--rv-blue)" />
                        {{ __('Personal details') }}
                    </flux:heading>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="name" :label="__('Name')" autocomplete="name" required />
                        <flux:input wire:model="email" :label="__('Email')" type="email" autocomplete="email" required />
                        <flux:input wire:model="dob" :label="__('Date of birth')" type="date" autocomplete="bday" />
                        <flux:input wire:model="timezone" :label="__('Timezone')" :placeholder="__('UTC')" list="timezones" required />
                        <datalist id="timezones">
                            @foreach (DateTimeZone::listIdentifiers() as $zone)
                                <option value="{{ $zone }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </section>

                <section class="space-y-4 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                    <flux:heading level="2" size="lg" class="rv-card-title flex items-center gap-2">
                        <flux:icon.heart class="size-5 text-(--rv-blue)" />
                        {{ __('Health profile') }}
                    </flux:heading>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:select wire:model="sex" :label="__('Sex')">
                            <flux:select.option value="">—</flux:select.option>
                            <flux:select.option value="female">{{ __('Female') }}</flux:select.option>
                            <flux:select.option value="male">{{ __('Male') }}</flux:select.option>
                            <flux:select.option value="other">{{ __('Other') }}</flux:select.option>
                        </flux:select>
                        <flux:input wire:model="height_cm" :label="__('Height (cm)')" type="number" step="0.1" />
                        <flux:select wire:model="activity_level" :label="__('Activity level')" field:class="sm:col-span-2">
                            <flux:select.option value="">—</flux:select.option>
                            <flux:select.option value="sedentary">{{ __('Sedentary') }}</flux:select.option>
                            <flux:select.option value="light">{{ __('Light') }}</flux:select.option>
                            <flux:select.option value="moderate">{{ __('Moderate') }}</flux:select.option>
                            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="very_active">{{ __('Very active') }}</flux:select.option>
                        </flux:select>
                    </div>
                    <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800">
                        <flux:checkbox
                            wire:model.live="is_diabetic"
                            :label="__('I have diabetes')"
                            :description="__('Enables morning and evening glucose tracking and diabetes-aware coaching.')"
                        />

                        @if ($is_diabetic)
                            <div class="mt-4">
                                <flux:select wire:model="diabetes_type" :label="__('Diabetes type')" required>
                                    <flux:select.option value="">{{ __('Select the type diagnosed by your care team') }}</flux:select.option>
                                    <flux:select.option value="type_1">{{ __('Type 1 diabetes (including LADA)') }}</flux:select.option>
                                    <flux:select.option value="type_2">{{ __('Type 2 diabetes') }}</flux:select.option>
                                    <flux:select.option value="gestational">{{ __('Gestational diabetes') }}</flux:select.option>
                                    <flux:select.option value="other">{{ __('Other specific diabetes type') }}</flux:select.option>
                                </flux:select>
                                <flux:text class="mt-2 text-sm">
                                    {{ __('Use the type diagnosed by your clinician. Ritmovida does not diagnose or reclassify diabetes.') }}
                                </flux:text>
                            </div>
                        @endif
                    </div>
                </section>

                <section class="space-y-4 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                    <flux:heading level="2" size="lg" class="rv-card-title flex items-center gap-2">
                        <flux:icon.flag class="size-5 text-(--rv-blue)" />
                        {{ __('Goals') }}
                    </flux:heading>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="target_weight_kg" :label="__('Target weight (kg)')" type="number" step="0.01" />
                        <flux:input wire:model="target_calories_kcal" :label="__('Daily calorie target (kcal)')" type="number" />
                    </div>
                </section>
                <flux:button variant="primary" type="submit" class="w-full sm:w-auto">{{ __('Save changes') }}</flux:button>
            </form>
        </flux:card>

        <div class="grid min-w-0 items-start gap-5 md:grid-cols-2 xl:grid-cols-1">
            <flux:card class="min-w-0">
                <form wire:submit="updateLocale" class="space-y-4">
                    <flux:heading level="2" size="lg" class="rv-card-title flex items-center gap-2">
                        <flux:icon.language class="size-5 text-(--rv-blue)" />
                        {{ __('Language') }}
                    </flux:heading>
                    <flux:select wire:model="locale" :aria-label="__('Language')">
                        @foreach (config('heartbeat.locales') as $code => $label)
                            <flux:select.option value="{{ $code }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="locale" />
                    <flux:button type="submit" class="w-full">{{ __('Save language') }}</flux:button>
                </form>
            </flux:card>

            <flux:card class="min-w-0 space-y-4">
                <flux:heading level="2" size="lg" class="rv-card-title flex items-center gap-2">
                    <flux:icon.lock-closed class="size-5 text-(--rv-blue)" />
                    {{ auth()->user()->hasChosenPassword() ? __('Change password') : __('Set a password') }}
                </flux:heading>
                @if (auth()->user()->hasSyntheticAppleEmail())
                    <flux:text>{{ __('Add a real email above and save it first — signing in with email needs a deliverable address.') }}</flux:text>
                @else
                    <form wire:submit="updatePassword" class="space-y-4">
                        @if (auth()->user()->hasChosenPassword())
                            <flux:input wire:model="current_password" :label="__('Current password')" type="password" autocomplete="current-password" viewable required />
                        @else
                            <flux:text>{{ __('Set a password so you can also sign in with your email, alongside Apple.') }}</flux:text>
                        @endif

                        <flux:input wire:model="password" :label="__('New password')" type="password" autocomplete="new-password" viewable required />
                        <flux:input wire:model="password_confirmation" :label="__('Confirm new password')" type="password" autocomplete="new-password" viewable required />

                        <flux:button type="submit" class="w-full">
                            {{ auth()->user()->hasChosenPassword() ? __('Change password') : __('Set password') }}
                        </flux:button>
                    </form>
                @endif
            </flux:card>
        </div>
    </div>
</div>
