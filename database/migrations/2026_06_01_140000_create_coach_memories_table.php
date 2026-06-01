<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_memories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind')->default('fact');
            $table->text('content');
            // sha256 of the normalised content; the dedup key. Scoped per user so two users can hold
            // the same fact without colliding.
            $table->string('content_hash');
            $table->unsignedTinyInteger('salience')->default(3);
            $table->string('source')->default('coach');
            // Soft-supersede: the coach deactivates a fact that is no longer true; recall reads active
            // only. A user-initiated delete hard-removes the row (real forget).
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_recalled_at')->nullable();
            $table->unsignedInteger('recall_count')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'content_hash']);
            $table->index(['user_id', 'is_active', 'salience']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_memories');
    }
};
