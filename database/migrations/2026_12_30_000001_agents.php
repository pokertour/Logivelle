<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('digest', 64)->unique();
            $t->string('version')->nullable();
            $t->text('inventory')->nullable();
            $t->unsignedBigInteger('queued')->default(0);
            $t->unsignedBigInteger('dropped')->default(0);
            $t->timestamp('seen')->nullable();
        });
        Schema::create('agent_routes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->string('source', 120);
            $t->boolean('enabled')->default(true);
            $t->unique(['agent_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_routes');
        Schema::dropIfExists('agents');
    }
};
