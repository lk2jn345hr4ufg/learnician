<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Business directory categories keep the old URLs: /cyprus/en/offline-business/{slug}, /cyprus/ru/business/{slug}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('category_slug', 120)->nullable()->after('category')->index();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('category_slug'));
    }
};
