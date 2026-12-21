<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn ($t) => $t->string('geo_path', 100)->nullable());
        Schema::table('monitors', function ($t) {
            $t->string('geo_query', 500)->nullable();
            $t->string('geo_group')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('monitors', fn ($t) => $t->dropColumn(['geo_query', 'geo_group']));
        Schema::table('streams', fn ($t) => $t->dropColumn('geo_path'));
    }
};
