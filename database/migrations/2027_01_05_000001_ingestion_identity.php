<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $t) {
            $t->string('signing_key', 64)->nullable();
            $t->timestamp('enroll_until')->nullable();
        });
        Schema::table('streams', function (Blueprint $t) {
            $t->string('ingest_mode', 16)->default('standard');
            $t->boolean('agents_only')->default(false);
            $t->string('signing_key', 64)->nullable();
            $t->string('client_cert', 64)->nullable();
            $t->text('source_networks')->nullable();
        });
        Schema::table('events', function (Blueprint $t) {
            $t->string('source_ip', 45)->nullable();
            $t->unsignedBigInteger('source_agent')->nullable();
            $t->string('source_auth', 16)->nullable();
            $t->string('source_key', 64)->nullable();
        });
        Schema::create('ingest_nonces', function (Blueprint $t) {
            $t->char('digest', 64)->primary();
            $t->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        // Never restore bearer access with a public identifier after rollback.
        DB::table('agents')->whereNotNull('signing_key')->orWhereNotNull('enroll_until')->eachById(function ($agent) {
            DB::table('agents')->where('id', $agent->id)->update(['digest' => bin2hex(random_bytes(32))]);
        });
        DB::table('streams')->where('ingest_mode', '!=', 'standard')->orWhere('agents_only', true)->orWhereNotNull('source_networks')->update(['digest' => null]);
        Schema::dropIfExists('ingest_nonces');
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn(['source_ip', 'source_agent', 'source_auth', 'source_key']));
        Schema::table('streams', fn (Blueprint $t) => $t->dropColumn(['ingest_mode', 'agents_only', 'signing_key', 'client_cert', 'source_networks']));
        Schema::table('agents', fn (Blueprint $t) => $t->dropColumn(['signing_key', 'enroll_until']));
    }
};
