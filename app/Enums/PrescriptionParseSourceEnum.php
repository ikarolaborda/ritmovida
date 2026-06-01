<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a prescription's medication lines were extracted. Deterministic sources
 * (QR / PDF text) are authoritative and need no AI; AI vision is the fallback.
 */
enum PrescriptionParseSourceEnum: string
{
    case Ai = 'ai';
    case QrCode = 'qr_code';
    case PdfText = 'pdf_text';

    public function label(): string
    {
        return match ($this) {
            self::Ai => __('AI'),
            self::QrCode => __('QR code'),
            self::PdfText => __('PDF text'),
        };
    }

    public function isDeterministic(): bool
    {
        return $this !== self::Ai;
    }
}
