<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Laravel\Paddle\Customer as CashierCustomer;

/**
 * Paddle customer mapped to `paddle_customers` so Cashier's tables never collide with the
 * Apple-subscription `subscriptions` table that the App Store backend already owns.
 */
class PaddleCustomer extends CashierCustomer
{
    protected $table = 'paddle_customers';
}
