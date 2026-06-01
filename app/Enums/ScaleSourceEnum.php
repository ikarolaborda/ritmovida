<?php

declare(strict_types=1);

namespace App\Enums;

enum ScaleSourceEnum: string
{
    case WebBluetooth = 'web_bluetooth';
    case App = 'app';
    case Sidecar = 'sidecar';
    case Manual = 'manual';
    case HealthKit = 'healthkit';

    /**
     * Whether records of this source originated from Heartbeat itself (our own
     * server-side decode or a user entry) rather than being imported from an
     * external store. Non-authoritative (HealthKit-origin) records must be
     * excluded from re-export to HealthKit to prevent sync loops.
     */
    public function isAuthoritative(): bool
    {
        return $this !== self::HealthKit;
    }
}
