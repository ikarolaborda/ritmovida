<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Pre-materialised bookable inventory rather than an availability-rule
     * engine. The app has no recurrence machinery anywhere, so a rule engine
     * would be net-new design with no precedent, and materialised rows reduce
     * the double-booking problem to a single row that can be claimed atomically.
     *
     * There is deliberately no practitioner_id: the brief is one named person,
     * not a marketplace, and unique(starts_at) is only correct under that
     * assumption. A second practitioner means adding the column and widening
     * the unique index to (practitioner_id, starts_at) before any rows exist.
     */
    public function up(): void
    {
        Schema::create('therapy_slots', function (Blueprint $table): void {
            $table->id();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('practitioner_timezone', 64);
            $table->date('local_date');
            $table->string('status', 16)->default('open');
            $table->timestampsTz();

            $table->unique(['starts_at'], 'therapy_slots_starts_at_unique');
            $table->index(['status', 'starts_at'], 'therapy_slots_status_starts_at_index');
            $table->index(['local_date'], 'therapy_slots_local_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapy_slots');
    }
};
