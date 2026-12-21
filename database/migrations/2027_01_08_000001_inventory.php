<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->json('catalog')->nullable();
            $table->json('ignored')->nullable();
        });
        Schema::table('agent_routes', function (Blueprint $table) {
            $table->string('channel', 8)->default('both');
            $table->integer('history')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('agents', fn (Blueprint $t) => $t->dropColumn(['catalog', 'ignored']));
        Schema::table('agent_routes', fn (Blueprint $t) => $t->dropColumn(['channel', 'history']));
    }
};
