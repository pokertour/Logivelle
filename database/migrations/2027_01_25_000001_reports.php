<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $t->string('cadence', 12);
            $t->unsignedTinyInteger('hour');
            $t->boolean('compare');
            $t->timestamp('next_at')->index();
            $t->unique(['subscription_id', 'cadence']);
        });
        Schema::table('alert_history', fn (Blueprint $t) => $t->string('report_key', 32)->nullable());
    }

    public function down(): void
    {
        Schema::table('alert_history', fn (Blueprint $t) => $t->dropColumn('report_key'));
        Schema::dropIfExists('report_schedules');
    }
};
