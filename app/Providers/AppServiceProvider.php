<?php

namespace App\Providers;

use App\Models\Billing\PaddleCustomer;
use App\Models\Billing\PaddleSubscription;
use App\Models\Billing\PaddleSubscriptionItem;
use App\Models\Billing\PaddleTransaction;
use App\Services\AppStore\AppStoreJwsVerifier;
use App\Services\AppStore\OpenSslAppStoreJwsVerifier;
use App\Services\Auth\AppleIdentityVerifier;
use App\Services\Auth\FirebaseAppleIdentityVerifier;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\Sources\AppleEntitlementSource;
use App\Services\Entitlements\Sources\CompEntitlementSource;
use App\Services\Entitlements\Sources\PaddleEntitlementSource;
use Illuminate\Support\ServiceProvider;
use Laravel\Paddle\Cashier;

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

        /*
         * The provider-agnostic entitlement spine. Sources are ordered: comp outranks any billed
         * entitlement, so it is evaluated first. Paddle is appended last — being OR-combined it can
         * only ADD entitlement, never de-entitle a comped or Apple-subscribed user.
         */
        $this->app->bind(
            EntitlementService::class,
            fn ($app): EntitlementService => new EntitlementService([
                $app->make(CompEntitlementSource::class),
                $app->make(AppleEntitlementSource::class),
                $app->make(PaddleEntitlementSource::class),
            ]),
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
        /*
         * Point Cashier at the paddle_*-prefixed models so its tables never collide with the
         * App Store backend's `subscriptions` table. The renamed published migrations and these
         * models are the only place the Paddle table names live.
         */
        Cashier::useCustomerModel(PaddleCustomer::class);
        Cashier::useSubscriptionModel(PaddleSubscription::class);
        Cashier::useSubscriptionItemModel(PaddleSubscriptionItem::class);
        Cashier::useTransactionModel(PaddleTransaction::class);
    }
}
