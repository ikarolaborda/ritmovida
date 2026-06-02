<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Prescriptions;

use App\Actions\Prescriptions\ParsePrescriptionMedications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class ParsePrescriptionMedicationsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_extracts_named_medications_and_drops_blank_rows(): void
    {
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'medications' => [
                    ['name' => 'Levothyroxine', 'dci' => 'levothyroxine sodium', 'dose' => '50 mcg', 'form' => 'tablet', 'posology' => '1x/day'],
                    ['name' => '', 'dci' => '', 'dose' => '', 'form' => '', 'posology' => ''],
                ],
            ]),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'rx').'.pdf';
        file_put_contents($path, '%PDF-1.4 fake');

        $result = app(ParsePrescriptionMedications::class)->execute($path, 'application/pdf');

        @unlink($path);

        $this->assertCount(1, $result);
        $this->assertSame('Levothyroxine', $result[0]['name']);
        $this->assertSame('50 mcg', $result[0]['dose']);
        // The active substance (DCI) the model inferred must survive to the review table.
        $this->assertSame('levothyroxine sodium', $result[0]['dci']);
    }

    #[Test]
    public function it_keeps_comma_separated_active_substances_for_combination_products(): void
    {
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'medications' => [
                    ['name' => 'Co-amoxiclav', 'dci' => 'amoxicillin, clavulanic acid', 'dose' => '875/125 mg', 'form' => 'tablet', 'posology' => '2x/day'],
                ],
            ]),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'rx').'.pdf';
        file_put_contents($path, '%PDF-1.4 fake');

        $result = app(ParsePrescriptionMedications::class)->execute($path, 'application/pdf');

        @unlink($path);

        $this->assertSame('amoxicillin, clavulanic acid', $result[0]['dci']);
    }

    #[Test]
    public function it_maps_the_app_locale_to_a_language_label(): void
    {
        $action = app(ParsePrescriptionMedications::class);

        $this->assertSame('Brazilian Portuguese (pt-BR)', $action->languageLabel('pt_BR'));
        $this->assertSame('English', $action->languageLabel('en'));
        $this->assertSame('fr', $action->languageLabel('fr'));
    }

    #[Test]
    public function it_instructs_the_ai_to_write_localizable_fields_in_the_app_language(): void
    {
        $prompt = app(ParsePrescriptionMedications::class)->prompt('Brazilian Portuguese (pt-BR)');

        $this->assertStringContainsString('Brazilian Portuguese (pt-BR)', $prompt);
        $this->assertStringContainsString('keep the medication name exactly as printed', $prompt);
    }
}
