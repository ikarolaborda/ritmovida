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
    }
}
