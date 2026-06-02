<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Prescriptions;

use App\Services\Prescriptions\PdfReceitaParser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PdfReceitaParserTest extends TestCase
{
    private PdfReceitaParser $parser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new PdfReceitaParser;
    }

    /**
     * Mirrors the real `pdftotext -raw` structure of an SNS Guia de Tratamento.
     * Drug names + identifiers are synthetic — no real prescription PHI.
     */
    private function rawText(): string
    {
        return implode("\n", [
            'Utente: SYNTHETIC PATIENT NAME',
            'Prescritor: SYNTHETIC DOCTOR',
            'Telefone: 900000000',
            'DCI / Nome, dosagem, forma farmacêutica, embalagem, posologia Quant.',
            'Validade da',
            'prescrição',
            'Encargos*',
            'Examplodrug alfa, 30 mg, Cápsula, Frasco - 30 unidade(s)',
            '1 cápsula, diário, duração prolongada, manhã.',
            '3',
            'Esta prescrição custa-lhe,',
            'no máximo € 45.04, a não',
            'ser que opte por um',
            'medicamento mais caro',
            '2027-06-02',
            '1',
            'Examplodrug beta [BrandX], 0.2 mg, Comprimido, Blister - 60 unidade(s)',
            '1 comprimido, diário, em jejum aos domingos.',
            '6',
            'Esta prescrição custa-lhe,',
            '2027-07-15',
            '2',
            'SupplementOnly 2,4g',
            '1 unidade, diário, 1/2 scoop em água ao acordar.',
            '4',
            '2027-06-02',
        ]);
    }

    #[Test]
    public function it_parses_pdf_text_into_medication_lines(): void
    {
        $items = $this->parser->parseText($this->rawText());

        /* SupplementOnly has no "unidade(s)" header — skipped (partial-result). */
        $this->assertCount(2, $items);

        $this->assertSame('Examplodrug alfa', $items[0]['name']);
        $this->assertSame('30 mg', $items[0]['dose']);
        $this->assertSame('Cápsula', $items[0]['form']);
        $this->assertSame('3', $items[0]['quantity']);
        $this->assertSame('2027-06-02', $items[0]['validity_date']);
        $this->assertSame('pdf_text', $items[0]['medication_name_source']);
        $this->assertStringContainsString('cápsula', $items[0]['posology']);

        $this->assertSame('Examplodrug beta [BrandX]', $items[1]['name']);
        $this->assertSame('0.2 mg', $items[1]['dose']);
        $this->assertSame('2027-07-15', $items[1]['validity_date']);
    }

    #[Test]
    public function it_does_not_pick_cost_text_as_posology(): void
    {
        $items = $this->parser->parseText($this->rawText());

        $this->assertStringNotContainsString('custa-lhe', $items[0]['posology']);
        $this->assertStringNotContainsString('máximo', $items[0]['posology']);
    }

    #[Test]
    public function it_does_not_emit_patient_or_prescriber_lines(): void
    {
        $serialized = (string) json_encode($this->parser->parseText($this->rawText()));

        $this->assertStringNotContainsString('SYNTHETIC PATIENT NAME', $serialized);
        $this->assertStringNotContainsString('SYNTHETIC DOCTOR', $serialized);
        $this->assertStringNotContainsString('900000000', $serialized);
    }

    #[Test]
    public function it_accepts_a_block_with_quantity_but_no_posology(): void
    {
        $text = implode("\n", [
            'Examplodrug gamma, 10 mg, Comprimido, Blister - 20 unidade(s)',
            '20',
            '2027-01-01',
        ]);

        $items = $this->parser->parseText($text);

        $this->assertCount(1, $items);
        $this->assertSame('20', $items[0]['quantity']);
        $this->assertSame('', $items[0]['posology']);
    }

    #[Test]
    public function it_accepts_a_block_with_posology_but_no_quantity(): void
    {
        $text = implode("\n", [
            'Examplodrug delta, 5 mg, Comprimido, Blister - 30 unidade(s)',
            '1 comprimido, diário.',
        ]);

        $items = $this->parser->parseText($text);

        $this->assertCount(1, $items);
        $this->assertSame('', $items[0]['quantity']);
        $this->assertStringContainsString('comprimido', $items[0]['posology']);
    }

    #[Test]
    public function it_skips_a_header_with_no_corroborating_fields(): void
    {
        $text = implode("\n", [
            'Examplodrug epsilon, 5 mg, Comprimido, Blister - 30 unidade(s)',
            'Examplodrug zeta, 7 mg, Comprimido, Blister - 30 unidade(s)',
            '1 comprimido, diário.',
            '9',
        ]);

        $items = $this->parser->parseText($text);

        /* The first header has no posology/quantity before the next header. */
        $this->assertCount(1, $items);
        $this->assertSame('Examplodrug zeta', $items[0]['name']);
    }

    #[Test]
    public function it_returns_empty_when_no_headers_match(): void
    {
        $text = "Just some prose.\nNo medication headers here.\nUtente: someone";

        $this->assertSame([], $this->parser->parseText($text));
    }

    #[Test]
    public function it_returns_empty_for_a_missing_file(): void
    {
        $this->assertSame([], $this->parser->parse('/tmp/definitely-not-a-real-receita-'.uniqid().'.pdf'));
    }
}
