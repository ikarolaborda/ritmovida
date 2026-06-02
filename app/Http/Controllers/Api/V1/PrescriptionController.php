<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Prescriptions\ParsePrescriptionMedications;
use App\Enums\PrescriptionParseSourceEnum;
use App\Enums\PrescriptionStatusEnum;
use App\Http\Requests\Api\V1\ConfirmPrescriptionRequest;
use App\Http\Requests\Api\V1\ScanPrescriptionRequest;
use App\Http\Requests\Api\V1\StorePrescriptionRequest;
use App\Http\Resources\Api\V1\PrescriptionResource;
use App\Models\Medication;
use App\Models\Prescription;
use App\Services\Prescriptions\PdfReceitaParser;
use App\Services\Prescriptions\SpmsReceitaParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PrescriptionController
{
    public function __construct(
        private readonly ParsePrescriptionMedications $parser,
        private readonly SpmsReceitaParser $receitaParser,
        private readonly PdfReceitaParser $pdfReceitaParser,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $prescriptions = $request->user()
            ->prescriptions()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit((int) $request->integer('limit', 20))
            ->get();

        return PrescriptionResource::collection($prescriptions);
    }

    public function store(StorePrescriptionRequest $request): JsonResponse
    {
        $file = $request->file(StorePrescriptionRequest::FILE);

        if (Prescription::query()->unprocessedDuplicateToday($request->user()->id, $file->getClientOriginalName())->exists()) {
            return response()->json([
                'error' => 'duplicate_pending',
                'message' => __('You already uploaded this file today and it hasn\'t been imported yet.'),
            ], JsonResponse::HTTP_CONFLICT);
        }

        $extension = $file->getClientOriginalExtension();

        $path = $file->storeAs(
            'prescriptions/'.$request->user()->id,
            (string) Str::uuid().'.'.$extension,
            'local',
        );

        $prescription = new Prescription;
        $prescription->forceFill([
            'user_id' => $request->user()->id,
            'original_filename' => $file->getClientOriginalName(),
            'path' => $path,
            'mime' => $file->getMimeType(),
            'status' => PrescriptionStatusEnum::Pending->value,
            'parse_source' => PrescriptionParseSourceEnum::Ai->value,
        ])->save();

        $absolutePath = Storage::disk('local')->path($path);

        /*
         * A deterministic failure must not deny the AI fallback, so a crash in
         * the PDF reader is swallowed to an empty result rather than failing the
         * whole upload.
         */
        $deterministic = [];

        if (strtolower($extension) === 'pdf') {
            try {
                $deterministic = $this->pdfReceitaParser->parse($absolutePath);
            } catch (\Throwable) {
                $deterministic = [];
            }
        }

        try {
            if ($deterministic !== []) {
                /*
                 * Deterministic-first: a clean pdftotext read skips the AI parser
                 * entirely. AI stays the fallback when this yields nothing.
                 */
                $prescription->forceFill([
                    'status' => PrescriptionStatusEnum::Parsed->value,
                    'parse_source' => PrescriptionParseSourceEnum::PdfText->value,
                    'parsed_json' => $deterministic,
                ])->save();
            } elseif (! $this->aiAvailable()) {
                $prescription->forceFill([
                    'status' => PrescriptionStatusEnum::Failed->value,
                    'error' => 'no_api_key',
                    'parsed_json' => [],
                ])->save();
            } else {
                $items = $this->parser->execute($absolutePath, $prescription->mime);

                $prescription->forceFill([
                    'status' => PrescriptionStatusEnum::Parsed->value,
                    'parsed_json' => $items,
                ])->save();
            }
        } catch (\Throwable $exception) {
            $prescription->forceFill([
                'status' => PrescriptionStatusEnum::Failed->value,
                'error' => Str::limit($exception->getMessage(), 500),
                'parsed_json' => [],
            ])->save();

            Log::warning('prescription.parse_failed', [
                'user_id' => $request->user()->id,
                'prescription_id' => $prescription->id,
                'error' => $exception->getMessage(),
            ]);
        } finally {
            /*
             * The upload is transient PHI: parsing is synchronous and the file is
             * never read again (confirm carries the edited items), so it is removed
             * immediately rather than lingering on ephemeral container storage.
             */
            Storage::disk('local')->delete($path);
        }

        return PrescriptionResource::make($prescription->refresh())
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    /**
     * Deterministic intake: the client scans the receita's QR code(s) and POSTs
     * the raw payloads. The server decodes them (no AI, no API key) into the
     * same reviewable item shape as the upload path. No file is ever stored, and
     * the patient-identifying fields the QR also carries are dropped at decode.
     */
    public function scan(ScanPrescriptionRequest $request): JsonResponse
    {
        $prescription = new Prescription;
        $prescription->forceFill([
            'user_id' => $request->user()->id,
            'original_filename' => 'receita-qr-scan',
            'path' => null,
            'mime' => null,
            'status' => PrescriptionStatusEnum::Pending->value,
            'parse_source' => PrescriptionParseSourceEnum::QrCode->value,
        ])->save();

        try {
            /** @var list<string> $payloads */
            $payloads = $request->validated(ScanPrescriptionRequest::QR_PAYLOADS);
            $rxNumber = $request->validated(ScanPrescriptionRequest::RX_NUMBER);

            $receita = $this->receitaParser->parse($payloads, $rxNumber);

            if ($receita->hasLines()) {
                $prescription->forceFill([
                    'status' => PrescriptionStatusEnum::Parsed->value,
                    'parsed_json' => $receita->toReviewItems(),
                ])->save();
            } else {
                $prescription->forceFill([
                    'status' => PrescriptionStatusEnum::Failed->value,
                    'error' => 'no_lines',
                    'parsed_json' => [],
                ])->save();
            }
        } catch (\Throwable $exception) {
            $prescription->forceFill([
                'status' => PrescriptionStatusEnum::Failed->value,
                'error' => 'parse_failed',
                'parsed_json' => [],
            ])->save();

            /*
             * Log only the exception class and identifiers — never the payloads
             * or the message, either of which could carry decoded PHI fragments.
             */
            Log::warning('prescription.scan_failed', [
                'user_id' => $request->user()->id,
                'prescription_id' => $prescription->id,
                'exception' => $exception::class,
            ]);
        }

        return PrescriptionResource::make($prescription->refresh())
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function confirm(ConfirmPrescriptionRequest $request, Prescription $prescription): JsonResponse
    {
        $this->authorizeOwnership($request, $prescription);

        /*
         * Idempotent: a repeated confirm (double tap, retry) is a no-op rather than
         * a duplicate import — the app has no optimistic locking anywhere.
         */
        if ($prescription->status === PrescriptionStatusEnum::Confirmed) {
            return $this->confirmResponse(0, $prescription);
        }

        $imported = 0;
        $confirmedItems = [];

        foreach ($request->validated(ConfirmPrescriptionRequest::ITEMS) as $item) {
            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $normalized = [
                'name' => $name,
                'dci' => trim((string) ($item['dci'] ?? '')),
                'dose' => trim((string) ($item['dose'] ?? '')),
                'form' => trim((string) ($item['form'] ?? '')),
                'posology' => trim((string) ($item['posology'] ?? '')),
            ];

            $confirmedItems[] = $normalized;

            $medication = new Medication;
            $medication->forceFill([
                'user_id' => $request->user()->id,
                'name' => $normalized['name'],
                'category' => 'medication',
                'dci' => $normalized['dci'] ?: null,
                'dose' => $normalized['dose'] ?: null,
                'form' => $normalized['form'] ?: null,
                'posology' => $normalized['posology'] ?: null,
                'active' => true,
                /*
                 * Server-controlled provenance — imported meds are marked
                 * prescription-origin and stay distinct from the manual CRUD path.
                 */
                'source' => 'prescription',
            ])->save();

            $imported++;
        }

        $prescription->forceFill([
            'status' => PrescriptionStatusEnum::Confirmed->value,
            'parsed_json' => $confirmedItems,
        ])->save();

        return $this->confirmResponse($imported, $prescription);
    }

    public function destroy(Request $request, Prescription $prescription): Response
    {
        $this->authorizeOwnership($request, $prescription);

        $prescription->delete();

        return response()->noContent();
    }

    private function confirmResponse(int $imported, Prescription $prescription): JsonResponse
    {
        return response()->json([
            'imported_count' => $imported,
            'prescription' => PrescriptionResource::make($prescription)->resolve(),
        ]);
    }

    private function aiAvailable(): bool
    {
        return filled(config('prism.providers.openai.api_key'));
    }

    /**
     * 404 (not 403) for a prescription the user doesn't own, so ownership isn't
     * leaked — the same convention as MedicationController.
     */
    private function authorizeOwnership(Request $request, Prescription $prescription): void
    {
        abort_unless($prescription->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);
    }
}
