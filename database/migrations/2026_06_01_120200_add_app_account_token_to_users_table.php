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
            // Stable per-user UUID the iOS client passes as the StoreKit2 appAccountToken so Apple
            // payloads map back to a user. Nullable + generated lazily; never an authentication key.
            $table->uuid('app_account_token')->nullable()->unique()->after('apple_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('app_account_token');
        });
    }
};
