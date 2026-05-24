<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Bluetooth;

use App\Services\Bluetooth\MiBcs2Decoder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(MiBcs2Decoder::class)]
final class MiBcs2DecoderTest extends TestCase
{
    private MiBcs2Decoder $decoder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decoder = new MiBcs2Decoder;
    }

    #[Test]
    public function it_decodes_a_stabilized_reading_with_impedance(): void
    {
        // ctrl0=0x00 (kg), ctrl1=0x22 (stabilized + has_impedance),
        // 2026-05-24 10:30:00, impedance=500 Ω, weight raw=15000 (=75.000 kg).
        $hex = '0022ea0705180a1e00f401983a';

        $m = $this->decoder->decode($hex);

        $this->assertSame(75_000, $m->weightGrams);
        $this->assertSame(500, $m->impedanceOhm);
        $this->assertTrue($m->stabilized);
        $this->assertTrue($m->hasImpedance);
        $this->assertFalse($m->unitIsLbs);
        $this->assertSame('2026-05-24T10:30:00+00:00', $m->measuredAt->toIso8601String());
        $this->assertSame($hex, $m->rawHex);
    }

    #[Test]
    public function it_decodes_a_stabilized_reading_without_impedance(): void
    {
        // ctrl0=0x00 (kg), ctrl1=0x20 (stabilized only), weight raw=16000 → 80.000 kg.
        $payload = pack('C13', 0x00, 0x20, 0xEA, 0x07, 0x05, 0x18, 0x00, 0x00, 0x00, 0x00, 0x00, 0x80, 0x3E);

        $m = $this->decoder->decode(bin2hex($payload));

        $this->assertSame(80_000, $m->weightGrams);
        $this->assertNull($m->impedanceOhm);
        $this->assertTrue($m->stabilized);
        $this->assertFalse($m->hasImpedance);
    }

    #[Test]
    public function it_decodes_a_pound_unit_reading(): void
    {
        // ctrl0=0x01 (lbs), ctrl1=0x20 (stabilized), weight raw=16500 → 165 lbs → ~74.84 kg.
        $payload = pack('C13', 0x01, 0x20, 0xEA, 0x07, 0x05, 0x19, 0x0A, 0x00, 0x00, 0x00, 0x00, 0x74, 0x40);

        $m = $this->decoder->decode(bin2hex($payload));

        $this->assertSame(74_843, $m->weightGrams);
        $this->assertTrue($m->unitIsLbs);
    }

    #[Test]
    public function it_zeroes_weight_when_removed_flag_is_set(): void
    {
        // ctrl1=0x80 (removed) — weight should be normalized to 0 regardless of raw.
        $payload = pack('C13', 0x00, 0x80, 0xEA, 0x07, 0x05, 0x18, 0x00, 0x00, 0x00, 0x00, 0x00, 0x98, 0x3A);

        $m = $this->decoder->decode(bin2hex($payload));

        $this->assertSame(0, $m->weightGrams);
        $this->assertFalse($m->stabilized);
    }

    #[Test]
    public function it_accepts_base64_payloads(): void
    {
        $payload = pack('C13', 0x00, 0x22, 0xEA, 0x07, 0x05, 0x18, 0x0A, 0x1E, 0x00, 0xF4, 0x01, 0x98, 0x3A);

        $m = $this->decoder->decode(base64_encode($payload));

        $this->assertSame(75_000, $m->weightGrams);
    }

    #[Test]
    public function it_rejects_payloads_of_wrong_length(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->decoder->decode('0011223344');
    }

    #[Test]
    public function it_rejects_empty_payloads(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->decoder->decode('');
    }
}
