<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Stored as a string + cast to AiFeatureEnum on the model (Postgres + SQLite portable;
            // no native enum so the test DB and prod share one schema).
            $table->string('feature', 32);
            // Calendar-month bucket (YYYY-MM) in the app timezone, computed at insert time. The quota
            // counts against this column directly, so monthly counting is timezone-correct and never
            // depends on comparing stored UTC timestamps to app-tz boundaries.
            $table->string('usage_period', 7);
            $table->timestamp('used_at');
            // Idempotency key: a retry/concurrent submission of the same call carries the same
            // fingerprint, so the unique index below collapses it to one charge. Nullable when a
            // surface can't produce one (NULLs are distinct, so they never collide).
            $table->string('request_fingerprint', 64)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'feature', 'used_at']);
            // DB-level idempotency guard against the read-then-insert race on retries.
            $table->unique(['user_id', 'feature', 'usage_period', 'request_fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usages');
    }
};
