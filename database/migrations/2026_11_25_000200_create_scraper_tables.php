<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One configured website section to crawl (a developer can have several).
        Schema::create('scrape_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('developer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('country_id')->constrained();
            $table->string('name');
            $table->string('base_url');
            $table->string('entity', 16)->default('property');     // property | project
            $table->json('discovery');                               // how to find item URLs
            $table->json('extraction')->nullable();                  // field => rule
            $table->json('defaults')->nullable();                    // default city/type/etc for new items
            $table->unsignedInteger('interval_hours')->default(24);
            $table->unsignedSmallInteger('missing_threshold')->default(3);
            $table->boolean('auto_apply_updates')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_status', 16)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('scrape_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scrape_source_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('running');      // running | success | partial | failed
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('urls_found')->default(0);
            $table->unsignedInteger('pages_fetched')->default(0);
            $table->unsignedInteger('items_new')->default(0);
            $table->unsignedInteger('items_updated')->default(0);
            $table->unsignedInteger('items_missing')->default(0);
            $table->unsignedInteger('items_deactivated')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            $table->longText('log')->nullable();
            $table->timestamps();
        });

        // Every URL ever found on a source, with its latest extracted data.
        Schema::create('scraped_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scrape_source_id')->constrained()->cascadeOnDelete();
            $table->string('url', 1024);
            $table->char('url_hash', 40);
            $table->nullableMorphs('target');                        // linked Property / Project once approved
            $table->string('state', 16)->default('pending');        // pending | approved | rejected
            $table->json('data')->nullable();                        // latest extracted values
            $table->char('data_hash', 40)->nullable();
            $table->json('pending_changes')->nullable();             // diff waiting for review (when auto-apply off)
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedBigInteger('last_seen_run_id')->nullable();
            $table->timestamp('last_changed_at')->nullable();
            $table->unsignedSmallInteger('missing_count')->default(0);
            $table->boolean('is_gone')->default(false);
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['scrape_source_id', 'url_hash']);
            $table->index(['state', 'is_gone']);
        });

        // Audit trail of what the scraper changed.
        Schema::create('scrape_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scraped_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scrape_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);                              // new | updated | gone | returned
            $table->json('diff')->nullable();
            $table->boolean('applied')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrape_changes');
        Schema::dropIfExists('scraped_items');
        Schema::dropIfExists('scrape_runs');
        Schema::dropIfExists('scrape_sources');
    }
};
