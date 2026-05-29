<?php

namespace App\Providers;

use App\Services\Auth\AppleIdentityVerifier;
use App\Services\Auth\FirebaseAppleIdentityVerifier;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            AppleIdentityVerifier::class,
            fn (): FirebaseAppleIdentityVerifier => new FirebaseAppleIdentityVerifier(
                array_values(array_filter([
                    (string) config('services.apple.client_id'),
                    (string) config('services.apple.web_client_id'),
                ])),
            ),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
