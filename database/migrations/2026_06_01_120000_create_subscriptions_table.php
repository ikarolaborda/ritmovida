<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Apple's stable per-subscription key; the upsert target for every transaction/notification.
            $table->string('original_transaction_id')->unique();
            $table->string('product_id');
            $table->string('status')->default('active');
            // The user<->Apple link the app sets at purchase (Product.PurchaseOption.appAccountToken);
            // lets webhook-first notifications map to a user without trusting client claims.
            $table->uuid('app_account_token')->nullable()->index();
            $table->string('environment')->default('Production');
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->boolean('auto_renew_status')->nullable();
            $table->string('last_transaction_id')->nullable();
            // Apple signedDate / transaction purchaseDate of the last applied event — the out-of-order guard.
            $table->timestamp('last_signed_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
