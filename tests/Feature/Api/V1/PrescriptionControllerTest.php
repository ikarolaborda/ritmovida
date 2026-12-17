<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Actions\Prescriptions\ParsePrescriptionMedications;
use App\Enums\PrescriptionStatusEnum;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Prescriptions\PdfReceitaParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class PrescriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    #[Test]
    public function the_prescription_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/prescriptions')->assertUnauthorized();
        $this->postJson('/api/v1/prescriptions', [])->assertUnauthorized();
        $this->postJson('/api/v1/prescriptions/scan', [])->assertUnauthorized();
        $this->postJson('/api/v1/prescriptions/1/confirm', [])->assertUnauthorized();
    }

    /**
     * Build a receita QR payload the way an SNS "Guia de Tratamento" prints it:
     * gzip then base64. Values are entirely synthetic — no real PHI.
     */
    private function receitaPayload(string $pipeText): string
    {
        return base64_encode(gzencode($pipeText));
    }

    #[Test]
    public function it_scans_receita_qr_payloads_into_reviewable_items(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $pipe = implode("\n", [
            'VER|1.3|',
            'CRC|2011000083567904900|RSP|12|2026-05-20|JANE PLACEHOLDER^^999888777|0|',
            'LRC|1|LN|S|2026-11-20|2|^^08110278|1 comprimido, diário|',
        ]);

        $this->postJson('/api/v1/prescriptions/scan', [
            'qr_payloads' => [$this->receitaPayload($pipe)],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'parsed')
            ->assertJsonPath('data.parse_source', 'qr_code')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', '')
            ->assertJsonPath('data.items.0.posology', '1 comprimido, diário')
            ->assertJsonPath('data.items.0.product_code', '08110278')
            ->assertJsonPath('data.items.0.medication_name_source', 'qr_product_code');

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $user->id,
            'status' => PrescriptionStatusEnum::Parsed->value,
            'parse_source' => 'qr_code',
        ]);
    }

    #[Test]
    public function it_does_not_expose_patient_identity_in_a_scan_response(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $pipe = implode("\n", [
            'CRC|2011000083567904900|RSP|12|2026-05-20|JANE PLACEHOLDER^^999888777|0|',
            'LRC|1|LN|S|2026-11-20|2|^^08110278|1 comprimido, diário|',
        ]);

        $response = $this->postJson('/api/v1/prescriptions/scan', [
            'qr_payloads' => [$this->receitaPayload($pipe)],
        ])->assertCreated();

        $body = $response->getContent();
        $this->assertStringNotContainsString('JANE PLACEHOLDER', (string) $body);
        $this->assertStringNotContainsString('999888777', (string) $body);
    }

    #[Test]
    public function it_returns_a_no_lines_failure_when_a_scan_has_no_medication_lines(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $pipe = implode("\n", [
            'VER|1.3|',
            'CRC|2011000083567904900|RSP|12|2026-05-20|JANE PLACEHOLDER^^999888777|0|',
            'DIP|',
        ]);

        $this->postJson('/api/v1/prescriptions/scan', [
            'qr_payloads' => [$this->receitaPayload($pipe)],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'no_lines')
            ->assertJsonCount(0, 'data.items');
    }

    #[Test]
    public function it_rejects_a_scan_with_no_payloads(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/prescriptions/scan', ['qr_payloads' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('qr_payloads');
    }

    #[Test]
    public function it_lists_a_file_less_scan_prescription_without_a_path(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Prescription::factory()->for($user)->create([
            'original_filename' => 'receita-qr-scan',
            'path' => null,
            'mime' => null,
            'parse_source' => 'qr_code',
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        $response = $this->getJson('/api/v1/prescriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.parse_source', 'qr_code')
            ->assertJsonPath('data.0.original_filename', 'receita-qr-scan');

        $this->assertArrayNotHasKey('path', $response->json('data.0'));
    }

    #[Test]
    public function it_uploads_and_parses_a_prescription_into_reviewable_items(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'medications' => [
                    ['name' => 'Paracetamol', 'dci' => 'paracetamol', 'dose' => '500 mg', 'form' => 'tablet', 'posology' => '1x/day'],
                    ['name' => '', 'dci' => '', 'dose' => '', 'form' => '', 'posology' => ''],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('guia.pdf', '%PDF-1.4 prescription bytes');

        $this->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'parsed')
            ->assertJsonPath('data.original_filename', 'guia.pdf')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Paracetamol')
            ->assertJsonPath('data.items.0.dose', '500 mg')
            ->assertJsonPath('data.message', null);

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $user->id,
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        /* Transient PHI: the uploaded file must not linger on disk after parsing. */
        $this->assertSame([], Storage::disk('local')->allFiles('prescriptions/'.$user->id));
    }

    #[Test]
    public function it_returns_a_graceful_failed_status_when_no_ai_key_is_configured(): void
    {
        config(['prism.providers.openai.api_key' => null]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('guia.pdf', '%PDF-1.4 prescription bytes');

        $this->withHeader('Accept-Language', str_replace('_', '-', app()->getLocale()))
            ->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'no_api_key')
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.message', __('AI parsing is unavailable (no API key configured). You can still add medications manually.'));

        $this->assertSame([], Storage::disk('local')->allFiles('prescriptions/'.$user->id));
    }

    #[Test]
    public function it_returns_an_empty_result_with_a_message_when_nothing_is_extractable(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        Prism::fake([
            StructuredResponseFake::make()->withStructured(['medications' => []]),
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('blank.png', 'fake png bytes');

        $this->withHeader('Accept-Language', str_replace('_', '-', app()->getLocale()))
            ->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'parsed')
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.message', __('No medications could be read from this file. Try a clearer scan or add them manually.'));
    }

    #[Test]
    public function it_marks_the_prescription_failed_without_leaking_the_parser_error(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        $this->mock(ParsePrescriptionMedications::class)
            ->shouldReceive('execute')
            ->andThrow(new \RuntimeException('upstream provider exploded with secret detail'));

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('guia.pdf', '%PDF-1.4 prescription bytes');

        $this->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'parse_failed')
            ->assertJsonMissing(['error' => 'upstream provider exploded with secret detail']);

        $this->assertSame([], Storage::disk('local')->allFiles('prescriptions/'.$user->id));
    }

    #[Test]
    public function it_rejects_a_disallowed_file_type(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/prescriptions', [
            'file' => UploadedFile::fake()->create('payload.exe', 10),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('file');
    }

    #[Test]
    public function it_rejects_an_oversized_file(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/prescriptions', [
            'file' => UploadedFile::fake()->create('huge.pdf', 9000),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('file');
    }

    #[Test]
    public function it_parses_a_pdf_deterministically_without_ai_when_pdftotext_yields_lines(): void
    {
        $this->mock(PdfReceitaParser::class)
            ->shouldReceive('parse')
            ->once()
            ->andReturn([
                [
                    'name' => 'Examplodrug alfa',
                    'dci' => '',
                    'dose' => '30 mg',
                    'form' => 'Cápsula',
                    'posology' => '1 cápsula, diário, manhã.',
                    'quantity' => '3',
                    'validity_date' => '2027-06-02',
                    'medication_name_source' => 'pdf_text',
                ],
            ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('guia.pdf', '%PDF-1.4 real-looking bytes');

        $this->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'parsed')
            ->assertJsonPath('data.parse_source', 'pdf_text')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Examplodrug alfa')
            ->assertJsonPath('data.items.0.medication_name_source', 'pdf_text');

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $user->id,
            'status' => PrescriptionStatusEnum::Parsed->value,
            'parse_source' => 'pdf_text',
        ]);

        $this->assertSame([], Storage::disk('local')->allFiles('prescriptions/'.$user->id));
    }

    #[Test]
    public function it_falls_back_to_ai_when_the_pdf_parser_throws(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        $this->mock(PdfReceitaParser::class)
            ->shouldReceive('parse')
            ->andThrow(new \RuntimeException('pdftotext blew up'));

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'medications' => [
                    ['name' => 'Paracetamol', 'dci' => 'paracetamol', 'dose' => '500 mg', 'form' => 'tablet', 'posology' => '1x/day'],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('guia.pdf', '%PDF-1.4 prescription bytes');

        $this->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'parsed')
            ->assertJsonPath('data.parse_source', 'ai')
            ->assertJsonPath('data.items.0.name', 'Paracetamol');
    }

    #[Test]
    public function it_does_not_run_the_pdf_parser_for_image_uploads(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);

        $this->mock(PdfReceitaParser::class)
            ->shouldNotReceive('parse');

        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'medications' => [
                    ['name' => 'Ibuprofen', 'dci' => '', 'dose' => '400 mg', 'form' => 'tablet', 'posology' => ''],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('photo.png', 'fake png bytes');

        $this->postJson('/api/v1/prescriptions', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'parsed')
            ->assertJsonPath('data.parse_source', 'ai')
            ->assertJsonPath('data.items.0.name', 'Ibuprofen');
    }

    #[Test]
    public function it_imports_reviewed_items_as_prescription_sourced_medications(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $prescription = Prescription::factory()->for($user)->create([
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        $this->postJson('/api/v1/prescriptions/'.$prescription->id.'/confirm', [
            'items' => [
                ['name' => 'Ibuprofen', 'dci' => 'ibuprofen', 'dose' => '400 mg', 'form' => 'tablet', 'posology' => '2x/day'],
                ['name' => 'Omeprazole', 'dci' => '', 'dose' => '20 mg', 'form' => '', 'posology' => ''],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('imported_count', 2)
            ->assertJsonPath('prescription.status', 'confirmed');

        $this->assertDatabaseHas('medications', [
            'user_id' => $user->id,
            'name' => 'Ibuprofen',
            'source' => 'prescription',
            'category' => 'medication',
            'active' => true,
        ]);

        $this->assertDatabaseHas('medications', [
            'user_id' => $user->id,
            'name' => 'Omeprazole',
            'source' => 'prescription',
            'dci' => null,
        ]);

        $this->assertDatabaseHas('prescriptions', [
            'id' => $prescription->id,
            'status' => PrescriptionStatusEnum::Confirmed->value,
        ]);
    }

    #[Test]
    public function it_is_idempotent_on_a_repeated_confirm(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $prescription = Prescription::factory()->for($user)->create([
            'status' => PrescriptionStatusEnum::Confirmed->value,
        ]);

        $this->postJson('/api/v1/prescriptions/'.$prescription->id.'/confirm', [
            'items' => [
                ['name' => 'Ibuprofen', 'dci' => '', 'dose' => '', 'form' => '', 'posology' => ''],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('imported_count', 0);

        $this->assertDatabaseCount('medications', 0);
    }

    #[Test]
    public function it_does_not_confirm_another_users_prescription(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $prescription = Prescription::factory()->for($other)->create([
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        $this->postJson('/api/v1/prescriptions/'.$prescription->id.'/confirm', [
            'items' => [
                ['name' => 'Ibuprofen', 'dci' => '', 'dose' => '', 'form' => '', 'posology' => ''],
            ],
        ])->assertNotFound();

        $this->assertDatabaseCount('medications', 0);
    }

    #[Test]
    public function it_requires_at_least_one_named_item_on_confirm(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $prescription = Prescription::factory()->for($user)->create([
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        $this->postJson('/api/v1/prescriptions/'.$prescription->id.'/confirm', ['items' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('items');

        $this->postJson('/api/v1/prescriptions/'.$prescription->id.'/confirm', [
            'items' => [['name' => '', 'dci' => '', 'dose' => '', 'form' => '', 'posology' => '']],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('items.0.name');
    }

    #[Test]
    public function it_lists_only_the_authenticated_users_prescriptions_without_exposing_the_path(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        Prescription::factory()->for($user)->create(['original_filename' => 'mine.pdf']);
        Prescription::factory()->for($other)->create(['original_filename' => 'theirs.pdf']);

        $response = $this->getJson('/api/v1/prescriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.original_filename', 'mine.pdf');

        $this->assertArrayNotHasKey('path', $response->json('data.0'));
    }

    #[Test]
    public function it_rejects_a_duplicate_same_day_upload_with_409(): void
    {
        $user = User::factory()->create();
        Prescription::factory()->for($user)->create(['original_filename' => 'guia.pdf', 'status' => 'parsed']);
        Sanctum::actingAs($user);

        $this->post('/api/v1/prescriptions', [
            'file' => UploadedFile::fake()->create('guia.pdf', 120, 'application/pdf'),
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'duplicate_pending');

        $this->assertDatabaseCount('prescriptions', 1);
    }

    #[Test]
    public function it_deletes_a_prescription_for_the_owner(): void
    {
        $user = User::factory()->create();
        $prescription = Prescription::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/prescriptions/'.$prescription->id)->assertNoContent();

        $this->assertDatabaseMissing('prescriptions', ['id' => $prescription->id]);
    }

    #[Test]
    public function it_does_not_delete_another_users_prescription(): void
    {
        $prescription = Prescription::factory()->for(User::factory())->create();
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson('/api/v1/prescriptions/'.$prescription->id)->assertNotFound();

        $this->assertDatabaseHas('prescriptions', ['id' => $prescription->id]);
    }
}
