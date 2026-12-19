<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', fn (Blueprint $t) => $t->boolean('monitor_alerts')->default(false));
        Schema::table('events', function (Blueprint $t) {
            $t->string('request_id', 128)->nullable()->index();
            $t->string('release_name', 150)->nullable()->index();
            $t->unsignedSmallInteger('http_status')->nullable();
        });
        Schema::create('saved_searches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('expression', 500);
            $t->boolean('shared');
            $t->unique(['project_id', 'user_id', 'name']);
        });
        Schema::create('deployments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->string('release_name', 150);
            $t->string('environment', 80);
            $t->timestamp('created_at')->index();
        });
        Schema::create('monitors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16);
            $t->string('name', 60);
            $t->integer('minutes');
            $t->integer('threshold');
            $t->string('level', 12);
            $t->string('environment', 80)->nullable();
            $t->timestamp('created_at');
            $t->timestamp('last_ping')->nullable();
            $t->boolean('failed')->default(false);
            $t->boolean('firing')->default(false);
            $t->timestamp('changed_at')->nullable();
            $t->unique(['stream_id', 'name']);
        });
        Schema::create('monitor_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $t->boolean('firing');
            $t->timestamp('created_at');
            $t->unique(['monitor_id', 'subscription_id']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('monitor_alerts'));
        foreach (['monitor_notices', 'monitors', 'deployments', 'saved_searches'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('events', function (Blueprint $t) {
            $t->dropIndex(['request_id']);
            $t->dropIndex(['release_name']);
            $t->dropColumn(['request_id', 'release_name', 'http_status']);
        });
    }
};
