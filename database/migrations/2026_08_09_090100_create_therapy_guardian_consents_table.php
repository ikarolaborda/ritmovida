<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Booking is open from 16, and 16 and 17 year olds are still minors in
     * Brazil and across most of the EU, so a guardian record is required
     * before their first session. It holds a second person's contact details,
     * which is why it is a separate table with its own lifecycle rather than
     * more columns on profiles: it can be produced, reviewed and deleted on
     * its own terms.
     *
     * notice_version pins WHAT was agreed to. Without it a consent row proves
     * only that somebody clicked, not what they were told.
     */
    public function up(): void
    {
        Schema::create('therapy_guardian_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('guardian_name');
            $table->string('guardian_contact');
            $table->string('notice_version', 32);
            $table->timestampTz('consented_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'revoked_at'], 'therapy_guardian_consents_user_revoked_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapy_guardian_consents');
    }
};
