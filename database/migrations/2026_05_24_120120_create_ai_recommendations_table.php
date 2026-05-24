<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_recommendations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('title');
            $table->text('body_md');
            $table->timestampTz('generated_at');
            $table->jsonb('prompt_snapshot')->nullable();
            $table->jsonb('tool_calls')->nullable();
            $table->jsonb('sources')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'kind', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_recommendations');
    }
};
