<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn (Blueprint $t) => $t->boolean('deleting')->default(false));
        Schema::table('projects', fn (Blueprint $t) => $t->boolean('deleting')->default(false));
    }

    public function down(): void
    {
        Schema::table('streams', fn (Blueprint $t) => $t->dropColumn('deleting'));
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('deleting'));
    }
};
