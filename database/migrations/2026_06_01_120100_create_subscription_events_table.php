<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_events', function (Blueprint $table): void {
            $table->id();
            // App Store Server Notification UUID — UNIQUE is the replay-protection control.
            $table->uuid('notification_uuid')->unique();
            $table->string('type');
            $table->string('subtype')->nullable();
            $table->string('original_transaction_id')->nullable()->index();
            // Raw signed JWS, kept for audit + reconciliation reprojection.
            $table->text('signed_payload');
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
    }
};
