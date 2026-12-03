<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remembers deleted properties/projects so their old URLs 301-redirect to the developer page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deleted_listings', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);                       // property | project
            $table->unsignedBigInteger('listing_id');         // the id that was in the URL
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('developer_id')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            $table->unsignedBigInteger('property_type_id')->nullable();
            $table->string('title')->nullable();
            $table->string('reason', 32)->nullable();         // gone_from_source | manual
            $table->timestamps();
            $table->unique(['type', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_listings');
    }
};
