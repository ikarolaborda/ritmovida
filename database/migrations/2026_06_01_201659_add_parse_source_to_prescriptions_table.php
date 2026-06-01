<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescriptions', function (Blueprint $table): void {
            /*
             * Which channel produced the parsed lines (ai | qr_code | pdf_text).
             * Nullable so the pre-existing AI-uploaded rows stay valid.
             */
            $table->string('parse_source')->nullable();

            /*
             * QR scans have no uploaded file, so path becomes nullable rather than
             * carrying a meaningless placeholder for a file that never existed.
             */
            $table->string('path')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table): void {
            $table->dropColumn('parse_source');
            $table->string('path')->nullable(false)->change();
        });
    }
};
