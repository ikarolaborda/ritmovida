<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AppleCallbackController;
use App\Http\Controllers\Auth\AppleRedirectController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Coach\StreamCoachReplyController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Volt::route('/login', 'auth.login')
        ->name('login');

    Volt::route('/register', 'auth.register')
        ->name('register');

    Route::get('/auth/apple/redirect', AppleRedirectController::class)
        ->name('auth.apple.redirect');

    // Apple form_posts the identity token here; CSRF-exempt (cross-site POST) — the single-use
    // session `state` is the CSRF control.
    Route::post('/auth/apple/callback', AppleCallbackController::class)
        ->name('auth.apple.callback');
});

Route::middleware('auth')->group(function (): void {
    Volt::route('/dashboard', 'pages.dashboard')
        ->name('dashboard');

    Volt::route('/measurements', 'pages.measurements.index')
        ->name('measurements.index');

    Volt::route('/measurements/{reading}', 'pages.measurements.show')
        ->name('measurements.show');

    Volt::route('/meals', 'pages.meals.index')
        ->name('meals.index');

    Volt::route('/medications', 'pages.medications.index')
        ->name('medications.index');

    Volt::route('/prescriptions', 'pages.prescriptions.index')
        ->name('prescriptions.index');

    Volt::route('/workouts', 'pages.workouts.index')
        ->name('workouts.index');

    Volt::route('/goals', 'pages.goals.index')
        ->name('goals.index');

    Volt::route('/history', 'pages.history.index')
        ->name('history.index');

    Volt::route('/therapy', 'pages.therapy.index')
        ->name('therapy.index');

    Volt::route('/coach', 'coach.chat')
        ->name('coach');

    Route::post('/coach/conversations/{conversation}/reply-stream', StreamCoachReplyController::class)
        ->name('coach.reply_stream');

    Volt::route('/profile', 'pages.profile.edit')
        ->name('profile.edit');

    Volt::route('/plan', 'pages.plan.index')
        ->name('plan');

    Route::post('/logout', LogoutController::class)->name('logout');
});
