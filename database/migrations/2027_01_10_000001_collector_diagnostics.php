<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['agents', 'agent_routes'] as $name) {
            Schema::table($name, function (Blueprint $t) {
                $t->json('diagnostics')->nullable();
                $t->json('diagnostic_alert')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['agents', 'agent_routes'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropColumn(['diagnostics', 'diagnostic_alert']));
        }
    }
};
