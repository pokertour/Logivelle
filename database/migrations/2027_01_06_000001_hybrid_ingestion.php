<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['streams', 'agents'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->text('pq_key')->nullable());
        }
        Schema::table('events', fn (Blueprint $t) => $t->string('source_pq', 64)->nullable());
    }

    public function down(): void
    {
        if (DB::table('streams')->whereIn('ingest_mode', ['hybrid', 'hybrid_strict'])->exists() ||
            DB::table('agents')->whereNotNull('pq_key')->orWhereNotNull('enroll_until')->exists()) {
            throw new RuntimeException('Migrate hybrid streams and agents and finish enrollment before rollback.');
        }
        foreach (['streams', 'agents'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('pq_key'));
        }
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn('source_pq'));
    }
};
