<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Posts that are translations of each other share a group (set in the admin). No group = no translations.
        Schema::table('posts', function (Blueprint $t) {
            $t->string('translation_group', 36)->nullable()->after('slug')->index();
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('translation_group'));
    }
};
