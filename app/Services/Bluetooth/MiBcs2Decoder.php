<?php

declare(strict_types=1);

namespace App\Services\Bluetooth;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Decoder for the Xiaomi Mi Body Composition Scale 2 (MIBCS / MIBFS) Weight
 * Measurement characteristic (`0x2A9C`) within the standard Body Composition
 * Service (`0x181B`). The Mi firmware ships a 13-byte little-endian payload:
 *
 *     byte 0  : control flag byte 0
 *               - bit 0 (0x01) : weight in lbs (otherwise kg)
 *               - bit 4 (0x10) : weight in jin (Chinese pound)
 *     byte 1  : control flag byte 1
 *               - bit 1 (0x02) : impedance present (post-stabilization reading)
 *               - bit 5 (0x20) : weight stabilized
 *               - bit 7 (0x80) : weight removed (ignore reading)
 *     bytes 2..3   : year   (uint16 LE)
 *     byte 4       : month  (1..12)
 *     byte 5       : day    (1..31)
 *     byte 6       : hour   (0..23)
 *     byte 7       : minute (0..59)
 *     byte 8       : second (0..59)
 *     bytes 9..10  : impedance ohms (uint16 LE; 0 when absent)
 *     bytes 11..12 : raw weight (uint16 LE)
 *
 * Weight conversion:
 *   - kg  : raw / 200    (Mi firmware reports in 5 g resolution)
 *   - lbs : raw / 100
 *   - jin : raw / 100
 *
 * Reference: oliexdev/openScale `MiScale2` driver.
 */
final class MiBcs2Decoder
{
    private const PAYLOAD_LENGTH = 13;

    private const FLAG_UNIT_LBS = 0x01;

    private const FLAG_UNIT_JIN = 0x10;

    private const FLAG_HAS_IMPEDANCE = 0x02;

    private const FLAG_STABILIZED = 0x20;

    private const FLAG_REMOVED = 0x80;

    public function decode(string $payload, ?string $timezone = null): MiBcs2Measurement
    {
        $bytes = $this->normalize($payload);

        if (strlen($bytes) !== self::PAYLOAD_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'Mi BCS2 payload must be %d bytes, got %d.',
                self::PAYLOAD_LENGTH,
                strlen($bytes),
            ));
        }

        $u8 = static fn (int $offset): int => ord($bytes[$offset]);
        $u16le = static fn (int $offset): int => ord($bytes[$offset]) | (ord($bytes[$offset + 1]) << 8);

        $ctrl0 = $u8(0);
        $ctrl1 = $u8(1);

        $unitIsLbs = (bool) ($ctrl0 & self::FLAG_UNIT_LBS);
        $unitIsJin = (bool) ($ctrl0 & self::FLAG_UNIT_JIN);
        $stabilized = (bool) ($ctrl1 & self::FLAG_STABILIZED);
        $hasImpedance = (bool) ($ctrl1 & self::FLAG_HAS_IMPEDANCE);
        $removed = (bool) ($ctrl1 & self::FLAG_REMOVED);

        $year = $u16le(2);
        $month = max(1, min(12, $u8(4)));
        $day = max(1, min(31, $u8(5)));
        $hour = min(23, $u8(6));
        $minute = min(59, $u8(7));
        $second = min(59, $u8(8));

        $impedanceRaw = $u16le(9);
        $weightRaw = $u16le(11);

        $weightGrams = $this->weightGrams($weightRaw, $unitIsLbs, $unitIsJin);
        $impedanceOhm = ($hasImpedance && $impedanceRaw > 0) ? $impedanceRaw : null;

        $measuredAt = $this->resolveTimestamp($year, $month, $day, $hour, $minute, $second, $timezone);

        if ($removed) {
            $weightGrams = 0;
        }

        return new MiBcs2Measurement(
            weightGrams: $weightGrams,
            impedanceOhm: $impedanceOhm,
            stabilized: $stabilized,
            hasImpedance: $hasImpedance,
            unitIsLbs: $unitIsLbs,
            measuredAt: $measuredAt,
            rawHex: bin2hex($bytes),
        );
    }

    /**
     * Accept hex strings, base64, or raw binary indistinguishably.
     */
    private function normalize(string $payload): string
    {
        $trimmed = trim($payload);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Empty Mi BCS2 payload.');
        }

        if (preg_match('/^[0-9a-fA-F]+$/', $trimmed) === 1 && strlen($trimmed) % 2 === 0) {
            $bytes = hex2bin($trimmed);

            if ($bytes !== false) {
                return $bytes;
            }
        }

        $decoded = base64_decode($trimmed, strict: true);
        if ($decoded !== false && strlen($decoded) === self::PAYLOAD_LENGTH) {
            return $decoded;
        }

        return $payload;
    }

    private function weightGrams(int $raw, bool $unitIsLbs, bool $unitIsJin): int
    {
        if ($unitIsLbs) {
            return (int) round(($raw / 100.0) * 453.59237);
        }

        if ($unitIsJin) {
            return (int) round(($raw / 100.0) * 500.0);
        }

        return (int) round(($raw / 200.0) * 1000.0);
    }

    private function resolveTimestamp(
        int $year,
        int $month,
        int $day,
        int $hour,
        int $minute,
        int $second,
        ?string $timezone,
    ): CarbonImmutable {
        $tz = $timezone ?? config('app.timezone', 'UTC');

        if ($year < 2000 || $year > 2100) {
            return CarbonImmutable::now($tz);
        }

        try {
            return CarbonImmutable::create($year, $month, $day, $hour, $minute, $second, $tz);
        } catch (\Throwable) {
            return CarbonImmutable::now($tz);
        }
    }
}
