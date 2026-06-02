<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Laravel\Paddle\Subscription as CashierSubscription;

/**
 * Paddle subscription mapped to `paddle_subscriptions` so it stays separate from the Apple
 * `subscriptions` table (different bounded context, still owned by the App Store backend).
 */
class PaddleSubscription extends CashierSubscription
{
    protected $table = 'paddle_subscriptions';

    /**
     * Cashier infers the items() foreign key from the model name; renaming the model to
     * PaddleSubscription would shift it to `paddle_subscription_id`, but the published migration keeps
     * Cashier's `subscription_id` column. Pin it so the items relation resolves correctly.
     */
    public function getForeignKey(): string
    {
        return 'subscription_id';
    }
}
