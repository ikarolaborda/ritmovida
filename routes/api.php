<?php

declare(strict_types=1);

use App\Enums\TokenAbility;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\MealController;
use App\Http\Controllers\Api\V1\MeasurementController;
use App\Http\Controllers\Api\V1\Profile\ShowProfileController;
use App\Http\Controllers\Api\V1\Profile\UpdateProfileController;
use App\Http\Controllers\Api\V1\ScaleReadingController;
use App\Http\Controllers\Api\V1\WorkoutController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', RegisterController::class)->name('register');
        Route::post('login', LoginController::class)->name('login');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::get('me', MeController::class)->name('me');
            Route::post('logout', LogoutController::class)->name('logout');
        });

        Route::get('profile', ShowProfileController::class)->name('profile.show');
        Route::put('profile', UpdateProfileController::class)->name('profile.update');

        Route::apiResource('scale-readings', ScaleReadingController::class)
            ->only(['index', 'store', 'show']);

        // Already-derived external samples (e.g. HealthKit). Scoped so a narrow
        // watch/interop token can be granted just this ability.
        Route::post('measurements', [MeasurementController::class, 'store'])
            ->middleware('ability:'.TokenAbility::MeasurementsWrite->value)
            ->name('measurements.store');

        Route::apiResource('meals', MealController::class)
            ->only(['index', 'store']);

        Route::apiResource('workouts', WorkoutController::class)
            ->only(['index', 'store']);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', fn (Request $request) => $request->user());
});
