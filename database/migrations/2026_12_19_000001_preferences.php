<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('locale', 5)->nullable();
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
        });
        Schema::create('providers', function (Blueprint $t) {
            $t->id();
            $t->string('driver')->unique();
            $t->string('issuer');
            $t->string('client');
            $t->text('secret');
            $t->boolean('enabled')->default(false);
        });
        Schema::create('identities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $t->string('subject', 64);
            $t->unique(['provider_id', 'subject']);
            $t->unique(['provider_id', 'user_id']);
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('channel');
            $t->text('settings');
            $t->boolean('critical');
            $t->string('result')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->unique(['project_id', 'user_id', 'channel']);
        });
        Schema::create('deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->unique()->constrained()->cascadeOnDelete();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['deliveries', 'subscriptions', 'identities', 'providers'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['locale', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
    }
};
