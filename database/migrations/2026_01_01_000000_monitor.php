<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('admin')->default(false));
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->integer('quota')->default(1000);
            $t->integer('days')->default(30);
            $t->string('alert')->nullable();
        });
        Schema::create('members', function (Blueprint $t) {
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role');
            $t->primary(['project_id', 'user_id']);
        });
        Schema::create('streams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('digest', 64)->nullable()->unique();
            $t->timestamp('heartbeat')->nullable();
            $t->unique(['project_id', 'name']);
        });
        Schema::create('issues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->string('fingerprint', 64);
            $t->string('status')->default('open');
            $t->unique(['stream_id', 'fingerprint']);
        });
        Schema::create('events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->string('level');
            $t->string('environment');
            $t->text('message');
            $t->longText('payload');
            $t->timestamp('received')->index();
            $t->index(['issue_id', 'received']);
        });
    }

    public function down(): void
    {
        foreach (['events', 'issues', 'streams', 'members', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('admin'));
    }
};
