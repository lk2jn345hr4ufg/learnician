<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AI-rewritten description per language, kept apart from the scraped one (the scraper keeps updating that).
        foreach (['properties', 'projects'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->json('description_ai')->nullable();
                $t->string('ai_source_hash', 40)->nullable();      // hash of the original it was written from
                $t->timestamp('ai_rewritten_at')->nullable();
                $t->boolean('ai_locked')->default(false);           // edited by hand → never overwritten
            });
        }

        Schema::create('ai_rewrites', function (Blueprint $t) {
            $t->id();
            $t->morphs('subject');
            $t->string('model', 64);
            $t->string('status', 16);                               // ok | error
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rewrites');
        foreach (['properties', 'projects'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['description_ai', 'ai_source_hash', 'ai_rewritten_at', 'ai_locked']));
        }
    }
};
