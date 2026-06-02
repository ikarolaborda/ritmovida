<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            /*
             * A complimentary ("comp") paid entitlement granted manually (e.g. the owner, a
             * partner, staff). Non-null = active comp; it outranks every billed source and is
             * keyed off this column rather than any hardcoded user id. Set/cleared only by the
             * audited subscriptions:comp command.
             */
            $table->timestamp('subscription_comped_at')->nullable()->after('app_account_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('subscription_comped_at');
        });
    }
};
