<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Units created from a project page's units table (no page of their own on the developer site). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->unsignedBigInteger('scraped_item_id')->nullable()->after('source_url')->index();
            $table->string('unit_key', 191)->nullable()->after('scraped_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['scraped_item_id', 'unit_key']);
        });
    }
};
