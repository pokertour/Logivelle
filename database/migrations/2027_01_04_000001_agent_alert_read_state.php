<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_alerts', function (Blueprint $t) {
            $t->timestamp('read_at')->nullable();
            $t->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::table('agent_alerts', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'read_at']);
            $t->dropColumn('read_at');
        });
    }
};
