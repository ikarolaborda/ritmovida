<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Billing\PaddleCustomer;
use App\Models\Billing\PaddleSubscription;
use App\Models\Billing\PaddleSubscriptionItem;
use App\Models\Billing\PaddleTransaction;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Paddle\Cashier;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CashierPaddleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function cashier_models_map_to_paddle_prefixed_tables(): void
    {
        $this->assertSame('paddle_customers', (new PaddleCustomer)->getTable());
        $this->assertSame('paddle_subscriptions', (new PaddleSubscription)->getTable());
        $this->assertSame('paddle_subscription_items', (new PaddleSubscriptionItem)->getTable());
        $this->assertSame('paddle_transactions', (new PaddleTransaction)->getTable());
    }

    #[Test]
    public function cashier_is_bound_to_the_custom_models(): void
    {
        $this->assertSame(PaddleCustomer::class, Cashier::$customerModel);
        $this->assertSame(PaddleSubscription::class, Cashier::$subscriptionModel);
        $this->assertSame(PaddleSubscriptionItem::class, Cashier::$subscriptionItemModel);
        $this->assertSame(PaddleTransaction::class, Cashier::$transactionModel);
    }

    #[Test]
    public function the_paddle_tables_exist_and_the_apple_subscriptions_table_is_untouched(): void
    {
        $this->assertTrue(Schema::hasTable('paddle_subscriptions'));
        $this->assertTrue(Schema::hasTable('paddle_customers'));
        // The App Store backend's table and its replay-protected event log must still be separate.
        $this->assertTrue(Schema::hasTable('subscriptions'));
        $this->assertTrue(Schema::hasColumn('subscriptions', 'original_transaction_id'));
        $this->assertTrue(Schema::hasTable('subscription_events'));
    }

    #[Test]
    public function the_paddle_source_grants_entitlement_to_a_subscribed_user(): void
    {
        $user = User::factory()->create();
        $user->customer()->create(['paddle_id' => 'ctm_test', 'name' => $user->name, 'email' => $user->email]);
        $user->subscriptions()->create(['type' => 'default', 'paddle_id' => 'sub_test', 'status' => 'active']);

        $this->assertTrue($user->fresh()->subscribed());
        $this->assertTrue(app(EntitlementService::class)->hasActiveEntitlement($user->fresh()));
        $this->assertSame('paddle', app(EntitlementService::class)->entitlementSource($user->fresh()));
    }

    #[Test]
    public function a_user_without_a_paddle_subscription_is_not_entitled_via_paddle(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->subscribed());
        $this->assertFalse(app(EntitlementService::class)->hasActiveEntitlement($user));
    }

    #[Test]
    public function comp_still_outranks_paddle_in_source_order(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['subscription_comped_at' => now()])->save();

        // Comp is registered first, so it wins the reported source even if Paddle would also entitle.
        $this->assertSame('comp', app(EntitlementService::class)->entitlementSource($user));
    }
}
