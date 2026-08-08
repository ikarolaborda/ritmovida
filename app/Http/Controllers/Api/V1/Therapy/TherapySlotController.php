<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Therapy;

use App\Http\Resources\Api\V1\TherapySlotResource;
use App\Models\TherapySlot;
use App\Services\Therapy\TherapyEligibilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The bookable inventory.
 *
 * Availability is only listed to a client who could actually book it, so an
 * ineligible user is never shown a list of times they will be refused at the
 * last step.
 */
final class TherapySlotController
{
    public function __construct(private readonly TherapyEligibilityService $eligibility) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        if (! $this->eligibility->for($request->user())->allowsBooking()) {
            return TherapySlotResource::collection(collect());
        }

        $leadMinutes = (int) config('heartbeat.therapy.booking_lead_minutes', 120);

        $slots = TherapySlot::query()
            ->bookable(CarbonImmutable::now()->addMinutes($leadMinutes))
            ->limit(100)
            ->get();

        return TherapySlotResource::collection($slots);
    }
}
