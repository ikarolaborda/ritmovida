<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Therapy;

use App\Actions\Therapy\BookTherapySlot;
use App\Actions\Therapy\CancelTherapyBooking;
use App\Enums\TherapyReasonCodeEnum;
use App\Exceptions\TherapyNotEligibleException;
use App\Exceptions\TherapySlotUnavailableException;
use App\Http\Requests\Api\V1\StoreTherapyBookingRequest;
use App\Http\Resources\Api\V1\TherapyBookingResource;
use App\Models\TherapyBooking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TherapyBookingController
{
    public function __construct(
        private readonly BookTherapySlot $bookTherapySlot,
        private readonly CancelTherapyBooking $cancelTherapyBooking,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $bookings = $request->user()
            ->therapyBookings()
            ->with('slot')
            ->orderByDesc('booked_at')
            ->limit(50)
            ->get();

        return TherapyBookingResource::collection($bookings);
    }

    public function store(StoreTherapyBookingRequest $request): JsonResponse
    {
        try {
            $booking = $this->bookTherapySlot->execute(
                $request->user(),
                (int) $request->validated(StoreTherapyBookingRequest::THERAPY_SLOT_ID),
                TherapyReasonCodeEnum::from((string) $request->validated(StoreTherapyBookingRequest::REASON_CODE)),
                (string) $request->validated(StoreTherapyBookingRequest::CLIENT_TIMEZONE),
                $request->validated(StoreTherapyBookingRequest::CLIENT_GENERATED_UUID),
            );
        } catch (TherapyNotEligibleException $exception) {
            return new JsonResponse([
                'message' => $exception->eligibility->label(),
                'reason' => $exception->eligibility->value,
            ], JsonResponse::HTTP_FORBIDDEN);
        } catch (TherapySlotUnavailableException) {
            /*
             * 409, not 422: the request was well formed and the client did
             * nothing wrong. Somebody else took the time first, and the right
             * client behaviour is to refresh availability and try again.
             */
            return new JsonResponse([
                'message' => __('That time was just taken. Please choose another.'),
            ], JsonResponse::HTTP_CONFLICT);
        }

        return TherapyBookingResource::make($booking->load('slot'))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function destroy(Request $request, TherapyBooking $therapyBooking): JsonResponse
    {
        /*
         * 404 rather than 403 on someone else's booking: the house rule
         * everywhere in this API is not to leak that a record exists.
         */
        abort_unless($therapyBooking->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);

        $cancelled = $this->cancelTherapyBooking->execute($therapyBooking);

        return TherapyBookingResource::make($cancelled->load('slot'))->response();
    }
}
