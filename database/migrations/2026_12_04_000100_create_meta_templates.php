<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admin-editable meta title/description templates per page type and language.
        Schema::create('meta_templates', function (Blueprint $t) {
            $t->id();
            $t->string('page_type', 32);
            $t->string('locale', 5);
            $t->string('title', 300)->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->unique(['page_type', 'locale']);
        });

        // Manual per-listing overrides (empty = generated from the template).
        foreach (['properties', 'projects'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->json('meta_title')->nullable();
                $t->json('meta_description')->nullable();
            });
        }

        // "in Paphos" / "в Пафосе" / "у Пафосі" — needed for natural titles in RU/UK.
        Schema::table('cities', fn (Blueprint $t) => $t->json('name_in')->nullable());
        Schema::table('countries', fn (Blueprint $t) => $t->json('name_in')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_templates');
        foreach (['properties', 'projects'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['meta_title', 'meta_description']));
        }
        Schema::table('cities', fn (Blueprint $t) => $t->dropColumn('name_in'));
        Schema::table('countries', fn (Blueprint $t) => $t->dropColumn('name_in'));
    }
};
