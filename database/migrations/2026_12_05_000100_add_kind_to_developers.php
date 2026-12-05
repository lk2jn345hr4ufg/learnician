<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // developer = builds its own projects; agency = resells other developers' projects (shown in "Agencies").
        Schema::table('developers', function (Blueprint $t) {
            $t->string('kind', 16)->default('developer')->after('slug')->index();
        });
    }

    public function down(): void
    {
        Schema::table('developers', fn (Blueprint $t) => $t->dropColumn('kind'));
    }
};
