<?php

declare(strict_types=1);

use App\Enums\TokenAbility;
use App\Http\Controllers\Api\V1\Ai\AiQuotaController;
use App\Http\Controllers\Api\V1\Apple\AppStoreNotificationController;
use App\Http\Controllers\Api\V1\Auth\AppleAuthController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\BloodGlucoseReadingController;
use App\Http\Controllers\Api\V1\Coach\CoachMemoryController;
use App\Http\Controllers\Api\V1\Coach\ConversationController;
use App\Http\Controllers\Api\V1\Coach\MessageController;
use App\Http\Controllers\Api\V1\Coach\RecommendationController;
use App\Http\Controllers\Api\V1\DailyActivityController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\EnergyBalanceController;
use App\Http\Controllers\Api\V1\EnergyBalanceHistoryController;
use App\Http\Controllers\Api\V1\EnergyBalanceInsightController;
use App\Http\Controllers\Api\V1\ExerciseController;
use App\Http\Controllers\Api\V1\GoalController;
use App\Http\Controllers\Api\V1\HistoryController;
use App\Http\Controllers\Api\V1\MealController;
use App\Http\Controllers\Api\V1\MealEstimateController;
use App\Http\Controllers\Api\V1\MealLabelScanController;
use App\Http\Controllers\Api\V1\MeasurementController;
use App\Http\Controllers\Api\V1\MedicationController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\Profile\ShowProfileController;
use App\Http\Controllers\Api\V1\Profile\UpdateProfileController;
use App\Http\Controllers\Api\V1\ScaleReadingController;
use App\Http\Controllers\Api\V1\Subscriptions\SubscriptionStatusController;
use App\Http\Controllers\Api\V1\Subscriptions\VerifySubscriptionController;
use App\Http\Controllers\Api\V1\Therapy\TherapyBookingController;
use App\Http\Controllers\Api\V1\Therapy\TherapySlotController;
use App\Http\Controllers\Api\V1\VitalReadingController;
use App\Http\Controllers\Api\V1\WorkoutController;
use App\Http\Controllers\Api\V1\WorkoutSuggestController;
use App\Http\Controllers\Coach\StreamCoachReplyController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', RegisterController::class)->name('register');
        Route::post('login', LoginController::class)->name('login');
        Route::post('apple', AppleAuthController::class)->name('apple');
    });

    // App Store Server Notifications v2. Public — Apple posts it and the JWS signature is the
    // authentication; the controller verifies the signature before trusting anything.
    Route::post('apple/asn', AppStoreNotificationController::class)->name('apple.asn');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::get('me', MeController::class)->name('me');
            Route::post('logout', LogoutController::class)->name('logout');
        });

        Route::get('profile', ShowProfileController::class)->name('profile.show');
        Route::put('profile', UpdateProfileController::class)->name('profile.update');

        /*
         * Unified, derived activity timeline (no history table) — merges scale
         * readings, meals, workouts, and daily logs via HistoryFeed.
         */
        Route::get('history', HistoryController::class)->name('history.index');

        Route::apiResource('scale-readings', ScaleReadingController::class)
            ->only(['index', 'store', 'show']);

        // Already-derived external samples (e.g. HealthKit). Scoped so a narrow
        // watch/interop token can be granted just this ability.
        Route::post('measurements', [MeasurementController::class, 'store'])
            ->middleware('ability:'.TokenAbility::MeasurementsWrite->value)
            ->name('measurements.store');

        // Gross daily active-energy total (Apple Health "Move"), keyed on a local
        // date. Same write scope as measurements — both are HealthKit-derived samples.
        Route::post('daily-activity', DailyActivityController::class)
            ->middleware('ability:'.TokenAbility::MeasurementsWrite->value)
            ->name('daily-activity.store');

        // Derived vital samples (heart rate, blood pressure) from HealthKit. Write
        // shares the measurements scope (both are external biometrics); the read is
        // a pure bounded query for the dashboard/coach, so it needs no extra ability.
        Route::post('vitals', [VitalReadingController::class, 'store'])
            ->middleware('ability:'.TokenAbility::MeasurementsWrite->value)
            ->name('vitals.store');
        Route::get('vitals', [VitalReadingController::class, 'index'])
            ->name('vitals.index');

        // User-entered morning/evening glucose journal. These entries supplement,
        // but never replace, the monitoring plan prescribed by a diabetes team.
        Route::get('blood-glucose-readings', [BloodGlucoseReadingController::class, 'index'])
            ->name('blood-glucose-readings.index');
        Route::post('blood-glucose-readings', [BloodGlucoseReadingController::class, 'store'])
            ->name('blood-glucose-readings.store');

        // Read-only AI quota for the client usage meter (web parity). Pure read — never blocks or
        // records — so it is not behind the `subscribed` gate.
        Route::get('ai/quota', AiQuotaController::class)->name('ai.quota');

        // Today's deterministic energy balance (exercise/movement/deficit) for the mobile
        // dashboard. Pure read, not AI — outside the `subscribed` gate so free users see it.
        Route::get('energy-balance', EnergyBalanceController::class)->name('energy-balance.show');

        // Day-by-day deficit history + deterministic trend/goal/today insights.
        // Pure read, not AI — outside the `subscribed` gate so free users see it.
        Route::get('energy-balance/history', EnergyBalanceHistoryController::class)
            ->name('energy-balance.history');

        // AI interpretation of the energy balance — gated like the other mobile AI surfaces.
        Route::post('energy-balance/insight', EnergyBalanceInsightController::class)
            ->middleware('subscribed')
            ->name('energy-balance.insight');

        // AI meal estimate (review-then-save; nothing persisted here). Declared before the
        // meals resource so the literal segment can't be captured by a resource param.
        Route::post('meals/estimate', MealEstimateController::class)
            ->middleware('subscribed')
            ->name('meals.estimate');

        // AI OCR of a packaged food's Nutrition Facts photo into reviewable per-100g
        // items. Same literal-before-resource ordering as meals/estimate.
        Route::post('meals/scan-label', MealLabelScanController::class)
            ->middleware('subscribed')
            ->name('meals.scan_label');

        Route::apiResource('meals', MealController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Workout catalog + AI suggestion, declared before the workouts resource.
        Route::get('exercises', ExerciseController::class)->name('exercises.index');
        Route::post('workouts/suggest', WorkoutSuggestController::class)
            ->middleware('subscribed')
            ->name('workouts.suggest');

        Route::apiResource('workouts', WorkoutController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::apiResource('goals', GoalController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::apiResource('medications', MedicationController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        /*
         * Prescription import: upload a PDF/photo (AI parse) or scan the receita
         * QR codes (deterministic server-side decode), parse it to a medication
         * list for review, then confirm to create prescription-sourced Medications.
         */
        Route::get('prescriptions', [PrescriptionController::class, 'index'])
            ->name('prescriptions.index');
        Route::post('prescriptions', [PrescriptionController::class, 'store'])
            ->name('prescriptions.store');
        Route::post('prescriptions/scan', [PrescriptionController::class, 'scan'])
            ->name('prescriptions.scan');
        Route::post('prescriptions/{prescription}/confirm', [PrescriptionController::class, 'confirm'])
            ->name('prescriptions.confirm');
        Route::delete('prescriptions/{prescription}', [PrescriptionController::class, 'destroy'])
            ->name('prescriptions.destroy');

        Route::post('device-tokens', [DeviceTokenController::class, 'store'])
            ->name('device-tokens.store');

        // Server-authoritative Apple subscription state. The client submits its signed transaction;
        // the server verifies it and recomputes entitlement (never trusts a client-posted status).
        Route::prefix('subscriptions')->name('subscriptions.')->group(function (): void {
            Route::post('verify', VerifySubscriptionController::class)->name('verify');
            Route::get('status', SubscriptionStatusController::class)->name('status');
        });

        Route::prefix('coach')->name('coach.')->group(function (): void {
            Route::get('conversations', [ConversationController::class, 'index'])
                ->name('conversations.index');

            // Reuses the web SSE controller verbatim — it authorizes via the
            // route-bound conversation owner and reads only $request->user(),
            // so it works unchanged under Bearer (Sanctum) auth.
            Route::get('conversations/{conversation}/stream', StreamCoachReplyController::class)
                ->middleware('subscribed')
                ->name('conversations.stream');

            Route::post('messages', [MessageController::class, 'store'])
                ->middleware('subscribed')
                ->name('messages.store');

            Route::get('recommendations', [RecommendationController::class, 'index'])
                ->name('recommendations.index');

            // What the coach remembers about the user, and the ability to erase it (transparency
            // + privacy). Not AI-gated: managing your own memory is always allowed.
            Route::get('memories', [CoachMemoryController::class, 'index'])
                ->name('memories.index');
            Route::delete('memories/{coachMemory}', [CoachMemoryController::class, 'destroy'])
                ->name('memories.destroy');
        });
    });

    /*
     * Psychotherapy session booking. Deliberately NOT behind the `subscribed`
     * middleware: access to counselling must not depend on a paid plan.
     */
    Route::middleware('auth:sanctum')->prefix('therapy')->name('therapy.')->group(function (): void {
        Route::get('slots', [TherapySlotController::class, 'index'])->name('slots.index');
        Route::get('bookings', [TherapyBookingController::class, 'index'])->name('bookings.index');
        Route::post('bookings', [TherapyBookingController::class, 'store'])->name('bookings.store');
        Route::delete('bookings/{therapyBooking}', [TherapyBookingController::class, 'destroy'])->name('bookings.destroy');
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', fn (Request $request) => $request->user());
});
