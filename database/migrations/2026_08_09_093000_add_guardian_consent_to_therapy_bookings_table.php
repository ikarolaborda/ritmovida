<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Pins the exact guardian consent a minor's booking was made under.
     *
     * Without it the consent is only checked at claim time and nothing
     * afterwards can answer "which permission was this session booked on".
     * restrictOnDelete means a consent that a booking depends on cannot be
     * erased: revoking is a state change that leaves the evidence in place,
     * which is the opposite of deleting it.
     *
     * Nullable because an adult booking has no guardian consent at all.
     */
    public function up(): void
    {
        Schema::table('therapy_bookings', function (Blueprint $table): void {
            $table->foreignId('therapy_guardian_consent_id')
                ->nullable()
                ->after('therapy_slot_id')
                ->constrained()
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('therapy_bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('therapy_guardian_consent_id');
        });
    }
};
