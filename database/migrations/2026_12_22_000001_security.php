<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn (Blueprint $t) => $t->timestamp('key_expires_at')->nullable());
        Schema::create('security_policy', function (Blueprint $t) {
            $t->id();
            $t->boolean('admin_mfa');
            $t->integer('password_min')->default(12);
            $t->integer('idle_minutes')->default(120);
            $t->integer('key_days')->default(0);
            $t->string('mask_fields', 500)->default('');
        });
        DB::table('security_policy')->insert([
            'id' => 1,
            'admin_mfa' => app()->isProduction() && ! DB::table('users')->exists(),
        ]);
        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor')->nullable();
            $t->string('action', 80);
            $t->string('target', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('security_policy');
        Schema::table('streams', fn (Blueprint $t) => $t->dropColumn('key_expires_at'));
    }
};
