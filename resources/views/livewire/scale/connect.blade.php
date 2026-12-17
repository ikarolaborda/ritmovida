<?php

use App\Actions\Scale\IngestScaleReading;
use App\Enums\ScaleSourceEnum;
use App\Models\ScaleReading;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Js;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public string $status = 'idle';

    public ?string $lastError = null;

    public ?int $lastReadingId = null;

    public function ingest(string $rawHex, ?string $deviceAddress = null): void
    {
        $this->status = 'saving';
        $this->lastError = null;

        try {
            $reading = app(IngestScaleReading::class)->execute(
                user: auth()->user(),
                payload: [
                    'raw_hex' => $rawHex,
                    'device_address' => $deviceAddress,
                ],
                source: ScaleSourceEnum::WebBluetooth,
            );

            if ($reading === null) {
                // Live settling frame — keep waiting for a stabilized reading.
                return;
            }

            $this->lastReadingId = $reading->id;
            $this->status = 'saved';

            $this->dispatch('scale-reading-ingested', readingId: $reading->id);
        } catch (\Throwable $exception) {
            $this->status = 'error';
            $this->lastError = __('Could not save the reading. Please try again.');

            Log::warning('scale.web_bluetooth.ingest_failed', [
                'user_id' => auth()->id(),
                'raw_hex' => $rawHex,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    #[Computed]
    public function lastReading(): ?ScaleReading
    {
        if ($this->lastReadingId === null) {
            return null;
        }

        return ScaleReading::query()
            ->where('user_id', auth()->id())
            ->with('bodyComposition')
            ->find($this->lastReadingId);
    }

    /**
     * Body fat, water, muscle, and BMI can only be derived once the profile
     * carries height, date of birth, and sex. Surface a nudge when they're
     * missing so a weight-only reading isn't mistaken for a bug.
     */
    #[Computed]
    public function profileNeedsCompletion(): bool
    {
        $profile = auth()->user()->profile;

        return $profile === null
            || $profile->height_cm === null
            || $profile->dob === null
            || $profile->sex === null;
    }

    #[Computed]
    public function bluetoothConfig(): array
    {
        return [
            'service_uuid' => config('heartbeat.scale.service_uuid'),
            'weight_char_uuid' => config('heartbeat.scale.weight_characteristic_uuid'),
            'name_prefixes' => config('heartbeat.scale.name_prefixes'),
        ];
    }
}; ?>

@use('App\Services\Health\MetricFormatter')

{{-- Blade does not run the @js() directive inside a Blade-component's
     attribute value, so we render the JSON via {{ Js::from() }} instead. --}}
<flux:card x-data="scalePairing({{ Js::from($this->bluetoothConfig) }})" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2" aria-live="polite">
        <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Pair your scale') }}</flux:heading>
        <flux:badge x-cloak x-show="status === 'connected'" color="emerald">{{ __('Connected') }}</flux:badge>
        <flux:badge x-cloak x-show="status === 'scanning'" color="zinc">{{ __('Scanning') }}</flux:badge>
    </div>

    <flux:text x-show="supported">
        {{ __('Connect via Web Bluetooth (Chrome/Edge desktop or Android). Safari/iOS users should install the Python sidecar.') }}
    </flux:text>
    <flux:text x-cloak x-show="!supported">
        {{ __('Web Bluetooth is unavailable in this browser. Use Chrome/Edge or the Python sidecar.') }}
    </flux:text>
    <div x-cloak x-show="supported" class="flex flex-wrap items-center gap-3">
        <flux:button x-on:click="connect()" x-bind:disabled="status === 'scanning' || status === 'connected'" variant="primary" icon="signal">
            <span x-show="status !== 'connected'">{{ __('Connect scale') }}</span>
            <span x-show="status === 'connected'">{{ __('Listening…') }}</span>
        </flux:button>
        <flux:button x-show="status === 'connected'" x-on:click="disconnect()" variant="ghost">
            {{ __('Disconnect') }}
        </flux:button>
    </div>
    <flux:callout x-cloak x-show="status === 'error'" variant="danger">
        {{ __('Could not connect to the scale. Check that it is nearby and try again.') }}
    </flux:callout>

    @if ($this->profileNeedsCompletion)
        <flux:callout variant="secondary" icon="user">
            <flux:callout.heading>{{ __('Complete your profile to unlock body metrics') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Body fat, muscle, water, and BMI need your height, date of birth, and sex. Without them the scale can only record weight.') }}
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('profile.edit')" wire:navigate size="sm">{{ __('Complete profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    @if ($this->lastReading)
        <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800" aria-live="polite">
            <flux:heading level="3">{{ __('Latest reading') }}</flux:heading>
            <dl class="mt-3 grid grid-cols-2 gap-y-2 text-sm tabular-nums [&_dd]:text-right [&_dd]:font-medium dark:[&_dt]:text-zinc-400">
                <dt class="text-zinc-500">{{ __('Weight') }}</dt>
                <dd>{{ MetricFormatter::number($this->lastReading->weightInKg()) }} kg</dd>
                @if ($this->lastReading->impedance_ohm)
                    <dt class="text-zinc-500">{{ __('Impedance') }}</dt>
                    <dd>{{ MetricFormatter::number($this->lastReading->impedance_ohm) }} Ω</dd>
                @endif
                @if ($this->lastReading->bodyComposition?->body_fat_pct)
                    <dt class="text-zinc-500">{{ __('Body fat') }}</dt>
                    <dd>{{ MetricFormatter::number($this->lastReading->bodyComposition->body_fat_pct) }} %</dd>
                @endif
                @if ($this->lastReading->bodyComposition?->bmi)
                    <dt class="text-zinc-500">{{ __('BMI') }}</dt>
                    <dd>{{ MetricFormatter::number($this->lastReading->bodyComposition->bmi) }}</dd>
                @endif
            </dl>
        </div>
    @endif

    @if ($lastError)
        <flux:callout variant="danger">{{ $lastError }}</flux:callout>
    @endif
</flux:card>

@script
<script>
Alpine.data('scalePairing', (config) => ({
    status: 'idle',
    supported: typeof navigator !== 'undefined' && !! navigator.bluetooth,
    device: null,
    characteristic: null,

    init() {
        // Auto-reconnect to a scale this browser was already granted access to,
        // so the user doesn't have to click Connect every visit. Web Bluetooth
        // forbids a silent requestDevice() (needs a user gesture), but
        // getDevices() returns previously-permitted devices we can connect to
        // without the chooser. If none are granted, or the scale is off/out of
        // range, we fall back to idle and the manual button stays available.
        if (! this.supported || typeof navigator.bluetooth.getDevices !== 'function') {
            return;
        }

        navigator.bluetooth.getDevices()
            .then((devices) => {
                const known = this.pickKnownDevice(devices);
                if (known) {
                    this.connectDevice(known, true);
                }
            })
            .catch(() => {});
    },

    pickKnownDevice(devices) {
        const prefixes = config.name_prefixes || [];

        return devices.find((d) => d.name && prefixes.some((p) => d.name.startsWith(p)))
            ?? devices[0]
            ?? null;
    },

    async connect() {
        if (! this.supported) {
            this.status = 'error';
            return;
        }

        try {
            this.status = 'scanning';
            const filters = (config.name_prefixes || []).map(prefix => ({ namePrefix: prefix }));
            filters.push({ services: [config.service_uuid] });

            const device = await navigator.bluetooth.requestDevice({
                filters,
                optionalServices: [config.service_uuid],
            });

            await this.connectDevice(device, false);
        } catch (error) {
            // The user dismissing the device chooser is not a real failure — just
            // return to idle so the Connect button is usable again.
            if (error.name === 'NotFoundError' || error.name === 'AbortError') {
                this.status = 'idle';
                return;
            }

            this.status = 'error';
        }
    },

    async connectDevice(device, silent) {
        try {
            this.status = 'scanning';
            this.device = device;

            device.addEventListener('gattserverdisconnected', () => {
                this.status = 'idle';
            });

            const server = await device.gatt.connect();
            const service = await server.getPrimaryService(config.service_uuid);
            this.characteristic = await service.getCharacteristic(config.weight_char_uuid);

            await this.characteristic.startNotifications();
            this.characteristic.addEventListener('characteristicvaluechanged', (event) => {
                this.handleNotification(event.target.value);
            });

            this.status = 'connected';
        } catch (error) {
            // Silent auto-reconnect failures (scale off/out of range) are expected;
            // drop back to idle. Manual connect rethrows so connect() can report it.
            if (silent) {
                this.status = 'idle';
                return;
            }

            throw error;
        }
    },

    handleNotification(dataView) {
        const bytes = new Uint8Array(dataView.buffer);
        const hex = Array.from(bytes).map(b => b.toString(16).padStart(2, '0')).join('');

        // Bit 5 = weight stabilized, bit 7 = weight removed (step-off frame).
        // Only the stabilized, still-on-scale frame is a real measurement; the
        // removed frame reports zero weight and would persist a junk reading.
        const stabilized = (bytes[1] & 0x20) !== 0;
        const removed = (bytes[1] & 0x80) !== 0;
        if (! stabilized || removed) {
            return;
        }

        const deviceId = this.device ? this.device.id : null;
        this.$wire.call('ingest', hex, deviceId);
    },

    async disconnect() {
        try {
            if (this.characteristic) {
                await this.characteristic.stopNotifications();
            }
        } catch {
            // Disconnect the device even if notifications already stopped.
        } finally {
            if (this.device?.gatt?.connected) {
                this.device.gatt.disconnect();
            }
            this.status = 'idle';
        }
    },
}));
</script>
@endscript
