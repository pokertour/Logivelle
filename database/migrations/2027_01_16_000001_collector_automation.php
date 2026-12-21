<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collector_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->json('settings');
        });
        Schema::create('collector_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16);
            $t->string('pattern', 128);
            $t->unique(['agent_id', 'kind', 'pattern']);
        });
        Schema::table('agent_routes', fn (Blueprint $t) => $t->boolean('automated')->default(false));
        Schema::table('agents', fn (Blueprint $t) => $t->json('docker_watch')->nullable());
        Schema::create('discovery_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('summary', 240);
            $t->timestamp('created_at');
            $t->timestamp('read_at')->nullable();
            $t->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_alerts');
        Schema::table('agent_routes', fn (Blueprint $t) => $t->dropColumn('automated'));
        Schema::table('agents', fn (Blueprint $t) => $t->dropColumn('docker_watch'));
        Schema::dropIfExists('collector_rules');
        Schema::dropIfExists('collector_templates');
    }
};
