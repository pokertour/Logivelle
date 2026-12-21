<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn (Blueprint $table) => $table->boolean('api_only')->default(false));
    }

    public function down(): void
    {
        if (DB::table('streams')->where('api_only', true)->exists()) {
            throw new RuntimeException('Review API-only streams before removing their source restriction.');
        }
        Schema::table('streams', fn (Blueprint $table) => $table->dropColumn('api_only'));
    }
};
