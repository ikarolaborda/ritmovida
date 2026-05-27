<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meals', function (Blueprint $table): void {
            // Client-supplied idempotency key so an offline write queue can replay
            // a create without duplicating. Nullable: web/AI flows omit it, and
            // both Postgres and SQLite treat NULLs as distinct under a unique index.
            $table->uuid('client_generated_uuid')->nullable();

            $table->unique(['user_id', 'client_generated_uuid'], 'meals_user_client_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('meals', function (Blueprint $table): void {
            $table->dropUnique('meals_user_client_uuid_unique');
            $table->dropColumn('client_generated_uuid');
        });
    }
};
