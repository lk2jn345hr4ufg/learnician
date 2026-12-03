<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
        });

        // Markets: /cyprus/..., /kz/...
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();          // url segment: cyprus, kz
            $table->json('name');                            // {"en":"Cyprus","uk":"Кіпр","ru":"Кипр"}
            $table->json('locales');                         // ["en","uk","ru"]
            $table->string('default_locale', 5)->default('en');
            $table->string('currency', 3)->default('EUR');
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->json('slug');                            // per-locale slug: {"en":"paphos-en","uk":"pafos-ukr","ru":"paphos"}
            $table->json('aliases')->nullable();             // strings the scraper maps to this city
            $table->json('seo_text')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('property_types', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');                            // {"en":"apartments",...}
            $table->json('aliases')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('developers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();                // legacy: "745-olias-homes" or "inex"
            $table->string('website')->nullable();
            $table->string('logo')->nullable();
            $table->json('description')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // A residential complex / project (e.g. "Homer Residences")
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained();
            $table->foreignId('developer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('property_type_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');
            $table->string('slug');
            $table->json('description')->nullable();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('map_url')->nullable();
            $table->string('status', 16)->default('draft');            // draft | published | archived
            $table->string('sale_status', 16)->default('on_sale');     // on_sale | sold_out | off_market
            $table->string('construction_status', 32)->nullable();     // planned | in_progress | completed
            $table->date('completion_date')->nullable();
            $table->decimal('price_from', 14, 2)->nullable();
            $table->decimal('price_to', 14, 2)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->unsignedSmallInteger('bedrooms_min')->nullable();
            $table->unsignedSmallInteger('bedrooms_max')->nullable();
            $table->unsignedInteger('distance_to_sea')->nullable();    // metres
            $table->json('images')->nullable();
            $table->json('amenities')->nullable();
            $table->json('nearby')->nullable();                        // [{"name":"Olympion Beach","distance":"1.8 km"}]
            $table->string('source_url', 1024)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('off_market_at')->nullable();
            $table->timestamps();
            $table->index(['country_id', 'status', 'sale_status']);
        });

        // A unit for sale (apartment 305, villa 4...). Legacy URLs: /property/{id}-{slug}
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('developer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('property_type_id')->nullable()->constrained()->nullOnDelete();
            $table->json('title');
            $table->string('slug');
            $table->json('description')->nullable();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('map_url')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->decimal('vat_rate', 5, 2)->nullable();             // % e.g. 5.00 / 19.00
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('bathrooms')->nullable();
            $table->decimal('area_covered', 10, 2)->nullable();        // m²
            $table->decimal('area_veranda', 10, 2)->nullable();
            $table->decimal('area_plot', 10, 2)->nullable();
            $table->smallInteger('floor')->nullable();
            $table->unsignedInteger('distance_to_sea')->nullable();
            $table->string('status', 16)->default('draft');            // draft | published | archived
            $table->string('sale_status', 16)->default('available');   // available | reserved | sold | off_market
            $table->string('construction_status', 32)->nullable();
            $table->date('completion_date')->nullable();
            $table->json('images')->nullable();
            $table->json('features')->nullable();
            $table->json('nearby')->nullable();
            $table->string('source_url', 1024)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('off_market_at')->nullable();
            $table->timestamps();
            $table->index(['country_id', 'status', 'sale_status']);
            $table->index(['property_type_id', 'city_id']);
            $table->index('price');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 5);
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('cover')->nullable();
            $table->string('meta_description')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['locale', 'slug']);
        });

        // Static pages: /{locale}/articles/{slug}
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5);
            $table->string('slug');
            $table->string('title');
            $table->longText('body');
            $table->string('meta_description')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
            $table->unique(['locale', 'slug']);
        });

        // "Offline business" directory
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('category')->nullable();
            $table->json('description')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('logo')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('subject');                         // property / project
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('message')->nullable();
            $table->string('locale', 5)->nullable();
            $table->string('page_url', 1024)->nullable();
            $table->string('ip', 45)->nullable();
            $table->boolean('is_handled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['leads', 'businesses', 'pages', 'posts', 'properties', 'projects', 'developers', 'property_types', 'cities', 'countries'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_admin'));
    }
};
