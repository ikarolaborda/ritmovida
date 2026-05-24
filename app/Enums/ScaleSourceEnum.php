<?php

declare(strict_types=1);

namespace App\Enums;

enum ScaleSourceEnum: string
{
    case WebBluetooth = 'web_bluetooth';
    case Sidecar = 'sidecar';
    case Manual = 'manual';
}
