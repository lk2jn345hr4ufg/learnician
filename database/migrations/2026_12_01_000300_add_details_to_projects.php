<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('area_plot', 12, 2)->nullable()->after('bedrooms_max');     // total land, m²
            $table->unsignedInteger('units_total')->nullable()->after('area_plot');     // "Total Villas 7"
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['area_plot', 'units_total']));
    }
};
