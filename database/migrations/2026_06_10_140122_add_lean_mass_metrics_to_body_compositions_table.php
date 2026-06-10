<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('body_compositions', function (Blueprint $table): void {
            $table->unsignedInteger('fat_free_mass_g')->nullable()->after('muscle_mass_g');
            $table->decimal('ffmi', 4, 1)->nullable()->after('fat_free_mass_g');
            $table->decimal('ffmi_normalized', 4, 1)->nullable()->after('ffmi');
        });
    }

    public function down(): void
    {
        Schema::table('body_compositions', function (Blueprint $table): void {
            $table->dropColumn(['fat_free_mass_g', 'ffmi', 'ffmi_normalized']);
        });
    }
};
