<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn (Blueprint $table) => $table->string('preset', 24)->nullable());
    }

    public function down(): void
    {
        Schema::table('streams', fn (Blueprint $table) => $table->dropColumn('preset'));
    }
};
