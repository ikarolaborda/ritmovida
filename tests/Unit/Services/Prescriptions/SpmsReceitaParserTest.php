<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Prescriptions;

use App\Services\Prescriptions\SpmsReceitaParser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SpmsReceitaParserTest extends TestCase
{
    private SpmsReceitaParser $parser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new SpmsReceitaParser;
    }

    /**
     * Build a QR payload the way an SNS receita prints it: gzip then base64.
     * Values are entirely synthetic — no real prescription PHI is used.
     */
    private function payload(string $pipeText): string
    {
        return base64_encode(gzencode($pipeText));
    }

    private function twoLineReceita(): string
    {
        return implode("\n", [
            'VER|1.3|',
            'CRC|2011000083567904900|RSP|12|2026-05-20|JANE PLACEHOLDER^^999888777|0|',
            'EFR|500^^|111222333|',
            'PRO|111|22|DR EXAMPLE|333|912000000|',
            'LPR|44|||',
            'LRC|1|LN|S|2026-11-20|2|^^08110278|1 comprimido, diário, em jejum|',
            'LRC|2|LE|N|2026-12-01|1|^^05334567|2 comprimidos ao dia|',
            'DIP|',
        ]);
    }

    #[Test]
    public function it_decodes_qr_payloads_into_medication_lines(): void
    {
        $receita = $this->parser->parse([$this->payload($this->twoLineReceita())]);

        $this->assertSame('1.3', $receita->version);
        $this->assertSame('2011000083567904900', $receita->rxNumber);
        $this->assertSame([], $receita->warnings);
        $this->assertCount(2, $receita->lines);

        $first = $receita->lines[0];
        $this->assertSame(1, $first->lineNumber);
        $this->assertSame('08110278', $first->productCode);
        $this->assertSame('2', $first->quantity);
        $this->assertSame('2026-11-20', $first->validityDate);
        $this->assertSame('1 comprimido, diário, em jejum', $first->posologyText);

        $this->assertSame('05334567', $receita->lines[1]->productCode);
    }

    #[Test]
    public function it_maps_lines_into_the_review_item_shape_without_a_drug_name(): void
    {
        $receita = $this->parser->parse([$this->payload($this->twoLineReceita())]);

        $item = $receita->toReviewItems()[0];

        /* The QR carries no drug name — the user fills it in during review. */
        $this->assertSame('', $item['name']);
        $this->assertSame('1 comprimido, diário, em jejum', $item['posology']);
        $this->assertSame('08110278', $item['product_code']);
        $this->assertSame('2', $item['quantity']);
        $this->assertSame('2026-11-20', $item['validity_date']);
        $this->assertSame('qr_product_code', $item['medication_name_source']);
    }

    #[Test]
    public function it_does_not_expose_patient_identity_from_the_crc_record(): void
    {
        $receita = $this->parser->parse([$this->payload($this->twoLineReceita())]);

        $serialized = json_encode([
            'rx_number' => $receita->rxNumber,
            'lines' => $receita->toReviewItems(),
        ]);

        /* The CRC record holds the patient name + nº utente — neither may leak. */
        $this->assertStringNotContainsString('JANE PLACEHOLDER', (string) $serialized);
        $this->assertStringNotContainsString('999888777', (string) $serialized);
    }

    #[Test]
    public function it_tolerates_unknown_record_types_and_short_fields(): void
    {
        $text = implode("\n", [
            'VER|1.3|',
            'XYZ|some|future|segment|',
            'LRC|1|LN|S|2026-11-20|2|^^08110278|valid line|',
            'LRC|2',
            '',
        ]);

        $receita = $this->parser->parse([$this->payload($text)]);

        $this->assertCount(1, $receita->lines);
        $this->assertSame('08110278', $receita->lines[0]->productCode);
        $this->assertSame([], $receita->warnings);
    }

    #[Test]
    public function it_skips_payloads_that_are_not_valid_base64(): void
    {
        $receita = $this->parser->parse([
            'not valid base64 @@@',
            $this->payload($this->twoLineReceita()),
        ]);

        $this->assertContains('invalid_base64', $receita->warnings);
        $this->assertCount(2, $receita->lines);
    }

    #[Test]
    public function it_skips_payloads_that_are_not_gzip(): void
    {
        $receita = $this->parser->parse([
            base64_encode('plain text, not gzipped'),
            $this->payload($this->twoLineReceita()),
        ]);

        $this->assertContains('invalid_gzip', $receita->warnings);
        $this->assertCount(2, $receita->lines);
    }

    #[Test]
    public function it_deduplicates_lines_repeated_across_pages(): void
    {
        $page = implode("\n", [
            'CRC|2011000083567904900|RSP|12|2026-05-20|JANE PLACEHOLDER^^999888777|0|',
            'LRC|1|LN|S|2026-11-20|2|^^08110278|1 comprimido, diário|',
        ]);

        $receita = $this->parser->parse([
            $this->payload($page),
            $this->payload($page),
        ]);

        $this->assertCount(1, $receita->lines);
    }

    #[Test]
    public function it_prefers_the_decoded_rx_number_over_the_request_value(): void
    {
        $receita = $this->parser->parse(
            [$this->payload($this->twoLineReceita())],
            'request-supplied-different',
        );

        $this->assertSame('2011000083567904900', $receita->rxNumber);
    }

    #[Test]
    public function it_falls_back_to_the_request_rx_number_when_no_header_is_present(): void
    {
        $text = 'LRC|1|LN|S|2026-11-20|2|^^08110278|1 comprimido|';

        $receita = $this->parser->parse([$this->payload($text)], 'RX-FROM-REQUEST');

        $this->assertSame('RX-FROM-REQUEST', $receita->rxNumber);
        $this->assertCount(1, $receita->lines);
    }

    #[Test]
    public function it_returns_no_lines_for_payloads_without_line_records(): void
    {
        $text = implode("\n", [
            'VER|1.3|',
            'CRC|2011000083567904900|RSP|12|2026-05-20|JANE PLACEHOLDER^^999888777|0|',
            'DIP|',
        ]);

        $receita = $this->parser->parse([$this->payload($text)]);

        $this->assertFalse($receita->hasLines());
        $this->assertSame([], $receita->lines);
    }
}
