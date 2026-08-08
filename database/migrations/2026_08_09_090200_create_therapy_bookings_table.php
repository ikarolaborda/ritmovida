<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * restrictOnDelete on therapy_slot_id: a slot that somebody has booked
     * must not be deletable out from under them. cascadeOnDelete on user_id
     * matches every other table in the schema.
     *
     * reason_code is a bounded enum, never free text. client_timezone records
     * the zone the client actually saw the time in, so a later dispute about
     * "which 3pm" is answerable rather than guessed.
     */
    public function up(): void
    {
        Schema::create('therapy_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapy_slot_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('confirmed');
            $table->string('reason_code', 24);
            $table->string('client_timezone', 64);
            $table->string('notice_version', 32);
            $table->timestampTz('consented_at');
            $table->timestampTz('booked_at');
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('reminder_sent_at')->nullable();
            $table->uuid('client_generated_uuid')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'client_generated_uuid'], 'therapy_bookings_user_client_uuid_unique');
            $table->index(['user_id', 'status'], 'therapy_bookings_user_status_index');
            $table->index(['therapy_slot_id'], 'therapy_bookings_slot_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapy_bookings');
    }
};
