<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $t) {
            $t->integer('multiplier')->default(0);
            $t->integer('escalate_after')->default(0);
            $t->integer('cooldown')->default(0);
            $t->timestamp('mute_from')->nullable();
            $t->timestamp('mute_until')->nullable();
            $t->timestamp('last_trigger')->nullable();
            $t->timestamp('escalated_at')->nullable();
            $t->text('transitions')->nullable();
        });
        Schema::table('monitor_notices', fn (Blueprint $t) => $t->boolean('escalated')->default(false));
    }

    public function down(): void
    {
        Schema::table('monitor_notices', fn (Blueprint $t) => $t->dropColumn('escalated'));
        Schema::table('monitors', fn (Blueprint $t) => $t->dropColumn(['multiplier', 'escalate_after', 'cooldown', 'mute_from', 'mute_until', 'last_trigger', 'escalated_at', 'transitions']));
    }
};
