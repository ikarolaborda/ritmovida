<?php

declare(strict_types=1);

use App\Enums\TokenAbility;
use App\Http\Controllers\Api\V1\Auth\AppleAuthController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Coach\ConversationController;
use App\Http\Controllers\Api\V1\Coach\MessageController;
use App\Http\Controllers\Api\V1\Coach\RecommendationController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\ExerciseController;
use App\Http\Controllers\Api\V1\GoalController;
use App\Http\Controllers\Api\V1\HistoryController;
use App\Http\Controllers\Api\V1\MealController;
use App\Http\Controllers\Api\V1\MealEstimateController;
use App\Http\Controllers\Api\V1\MeasurementController;
use App\Http\Controllers\Api\V1\MedicationController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\Profile\ShowProfileController;
use App\Http\Controllers\Api\V1\Profile\UpdateProfileController;
use App\Http\Controllers\Api\V1\ScaleReadingController;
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

        // AI meal estimate (review-then-save; nothing persisted here). Declared before the
        // meals resource so the literal segment can't be captured by a resource param.
        Route::post('meals/estimate', MealEstimateController::class)->name('meals.estimate');

        Route::apiResource('meals', MealController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Workout catalog + AI suggestion, declared before the workouts resource.
        Route::get('exercises', ExerciseController::class)->name('exercises.index');
        Route::post('workouts/suggest', WorkoutSuggestController::class)->name('workouts.suggest');

        Route::apiResource('workouts', WorkoutController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::apiResource('goals', GoalController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::apiResource('medications', MedicationController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        /*
         * Prescription import: upload a PDF/photo, parse it to a medication list
         * for review, then confirm to create prescription-sourced Medications.
         */
        Route::get('prescriptions', [PrescriptionController::class, 'index'])
            ->name('prescriptions.index');
        Route::post('prescriptions', [PrescriptionController::class, 'store'])
            ->name('prescriptions.store');
        Route::post('prescriptions/{prescription}/confirm', [PrescriptionController::class, 'confirm'])
            ->name('prescriptions.confirm');

        Route::post('device-tokens', [DeviceTokenController::class, 'store'])
            ->name('device-tokens.store');

        Route::prefix('coach')->name('coach.')->group(function (): void {
            Route::get('conversations', [ConversationController::class, 'index'])
                ->name('conversations.index');

            // Reuses the web SSE controller verbatim — it authorizes via the
            // route-bound conversation owner and reads only $request->user(),
            // so it works unchanged under Bearer (Sanctum) auth.
            Route::get('conversations/{conversation}/stream', StreamCoachReplyController::class)
                ->name('conversations.stream');

            Route::post('messages', [MessageController::class, 'store'])
                ->name('messages.store');

            Route::get('recommendations', [RecommendationController::class, 'index'])
                ->name('recommendations.index');
        });
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', fn (Request $request) => $request->user());
});
