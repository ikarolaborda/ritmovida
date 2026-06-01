<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Resources\Api\V1\CoachMemoryResource;
use App\Models\CoachMemory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Lets a user see and delete what the coach remembers about them — the user-facing side of the
 * coach's long-term memory, so memory is transparent and erasable (privacy).
 */
final class CoachMemoryController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $memories = $request->user()
            ->coachMemories()
            ->orderByDesc('salience')
            ->orderByDesc('updated_at')
            ->get();

        return CoachMemoryResource::collection($memories);
    }

    public function destroy(Request $request, CoachMemory $coachMemory): Response
    {
        // A user-initiated delete is a real, irreversible forget (vs the coach's soft deactivate).
        abort_unless($request->user()->can('delete', $coachMemory), Response::HTTP_FORBIDDEN);

        $coachMemory->delete();

        return response()->noContent();
    }
}
