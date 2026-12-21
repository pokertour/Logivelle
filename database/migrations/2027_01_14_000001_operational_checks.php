<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $t) => $t->index(['level', 'http_status', 'received', 'issue_id'], 'events_status_window'));
        Schema::table('log_blocks', function (Blueprint $t) {
            $t->timestamp('checked_at')->nullable()->index();
            $t->boolean('check_failed')->default(false);
        });
        Schema::table('agents', function (Blueprint $t) {
            $t->unsignedBigInteger('reported_drops')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('agents', fn (Blueprint $t) => $t->dropColumn('reported_drops'));
        Schema::table('log_blocks', function (Blueprint $t) {
            $t->dropIndex(['checked_at']);
            $t->dropColumn(['checked_at', 'check_failed']);
        });
        Schema::table('events', fn (Blueprint $t) => $t->dropIndex('events_status_window'));
    }
};
