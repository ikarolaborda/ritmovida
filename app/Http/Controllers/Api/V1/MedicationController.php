<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreMedicationRequest;
use App\Http\Requests\Api\V1\UpdateMedicationRequest;
use App\Http\Resources\Api\V1\MedicationResource;
use App\Models\Medication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class MedicationController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'active' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $medications = $request->user()
            ->medications()
            ->when(
                $request->filled('active'),
                fn ($query) => $query->where('active', $request->boolean('active')),
            )
            /*
             * Active first, then most recently started, with an id tiebreak so the
             * order is stable when started_on collides or is null.
             */
            ->orderByRaw('active desc')
            ->orderByDesc('started_on')
            ->orderByDesc('id')
            ->limit((int) $request->integer('limit', 100))
            ->get();

        return MedicationResource::collection($medications);
    }

    public function store(StoreMedicationRequest $request): JsonResponse
    {
        $medication = new Medication;

        $medication->forceFill([
            'user_id' => $request->user()->id,
            ...$request->validated(),
            'active' => $request->validated(StoreMedicationRequest::ACTIVE) ?? true,
            /*
             * Server-controlled provenance: this endpoint only creates manual
             * entries, so a client can't pass off a record as prescription-origin.
             */
            'source' => 'manual',
        ])->save();

        return MedicationResource::make($medication)
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function update(UpdateMedicationRequest $request, Medication $medication): MedicationResource
    {
        $this->authorizeOwnership($request, $medication);

        $medication->forceFill($request->validated())->save();

        return MedicationResource::make($medication);
    }

    public function destroy(Request $request, Medication $medication): Response
    {
        $this->authorizeOwnership($request, $medication);

        $medication->delete();

        return response()->noContent();
    }

    /**
     * 404 (not 403) for a medication the user doesn't own, so ownership isn't
     * leaked — the same convention as GoalController.
     */
    private function authorizeOwnership(Request $request, Medication $medication): void
    {
        abort_unless($medication->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);
    }
}
