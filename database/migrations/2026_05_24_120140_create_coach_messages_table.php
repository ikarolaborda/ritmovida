<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coach_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->text('content');
            $table->jsonb('tool_calls')->nullable();
            $table->timestampsTz();

            $table->index('coach_conversation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_messages');
    }
};
