<?php

namespace App\Providers;

use App\Services\AppStore\AppStoreJwsVerifier;
use App\Services\AppStore\OpenSslAppStoreJwsVerifier;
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

        $this->app->bind(
            AppStoreJwsVerifier::class,
            fn (): OpenSslAppStoreJwsVerifier => new OpenSslAppStoreJwsVerifier(
                $this->trustedAppleRootCertificates(),
            ),
        );
    }

    /**
     * Resolve the configured Apple Root CA PEM(s) from inline config or a file path.
     *
     * @return list<string>
     */
    private function trustedAppleRootCertificates(): array
    {
        $inline = (string) config('heartbeat.subscriptions.apple_root_ca');
        $path = (string) config('heartbeat.subscriptions.apple_root_ca_path');

        $certificates = [];

        if ($inline !== '') {
            $certificates[] = $inline;
        }

        if ($path !== '' && is_file($path)) {
            $contents = file_get_contents($path);

            if ($contents !== false) {
                $certificates[] = $contents;
            }
        }

        return $certificates;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
