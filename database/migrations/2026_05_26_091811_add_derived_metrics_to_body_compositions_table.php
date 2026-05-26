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
            $table->decimal('protein_pct', 5, 2)->nullable()->after('water_pct');
            $table->unsignedInteger('ideal_weight_g')->nullable()->after('bmi');
            $table->string('body_type')->nullable()->after('ideal_weight_g');
            $table->unsignedTinyInteger('body_score')->nullable()->after('body_type');
        });
    }

    public function down(): void
    {
        Schema::table('body_compositions', function (Blueprint $table): void {
            $table->dropColumn(['protein_pct', 'ideal_weight_g', 'body_type', 'body_score']);
        });
    }
};
