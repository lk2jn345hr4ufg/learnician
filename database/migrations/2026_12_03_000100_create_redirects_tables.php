<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 1024);                 // "/old/page", "/blog/*", "#^/p/(\d+)$#"
            $table->char('from_hash', 40)->index();            // sha1 of normalised path for exact lookups
            $table->string('match_type', 8)->default('exact'); // exact | prefix | regex
            $table->string('to_url', 1024);                    // "/cyprus/en/blog", "https://…", may use $1
            $table->unsignedSmallInteger('status')->default(301);
            $table->boolean('preserve_query')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // Every 404 the site served — the to-do list for new redirects after the migration.
        Schema::create('not_found_logs', function (Blueprint $table) {
            $table->id();
            $table->string('path', 1024);
            $table->char('path_hash', 40)->unique();
            $table->unsignedInteger('hits')->default(0);
            $table->string('referer', 1024)->nullable();
            $table->boolean('is_ignored')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index(['is_ignored', 'hits']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('not_found_logs');
        Schema::dropIfExists('redirects');
    }
};
