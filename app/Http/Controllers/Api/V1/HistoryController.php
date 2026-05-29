<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\HistoryResource;
use App\Services\Health\HistoryFeed;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class HistoryController
{
    public function __construct(private readonly HistoryFeed $historyFeed) {}

    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /*
             * Window start, inclusive (>=) on each source's natural timestamp — the
             * iOS 7/30/60/all selector sends this. Not the delta-sync updated_at>
             * cursor used by the workouts/goals index.
             */
            'since' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $feed = $this->historyFeed->forUser(
            $request->user(),
            $request->date('since'),
            (int) $request->integer('limit', 200),
        );

        return HistoryResource::collection($feed);
    }
}
