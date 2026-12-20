<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instance_options', function (Blueprint $t) {
            $t->string('name')->primary();
            $t->text('value');
        });
        Schema::create('read_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('digest', 64)->unique();
            $t->string('scope');
            $t->timestamp('expires_at');
        });
        Schema::table('users', fn (Blueprint $t) => $t->text('dashboard')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('read_tokens');
        Schema::dropIfExists('instance_options');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('dashboard'));
    }
};
