<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('quiet_start', 5)->nullable();
            $t->string('quiet_end', 5)->nullable();
        });
        Schema::table('projects', function (Blueprint $t) {
            $t->unsignedInteger('digest_minutes')->default(0);
            $t->unsignedInteger('unclaimed_minutes')->default(0);
        });
        Schema::table('issues', fn (Blueprint $t) => $t->timestamp('escalate_due')->nullable()->index());
        Schema::table('deliveries', function (Blueprint $t) {
            $t->timestamp('due')->nullable()->index();
            $t->text('batches')->nullable();
            $t->text('processing')->nullable();
        });
        Schema::create('alert_windows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stream_id')->nullable()->constrained()->cascadeOnDelete();
            $t->timestamp('starts');
            $t->timestamp('ends');
            $t->index(['project_id', 'ends']);
        });
        Schema::create('alert_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $t->string('label', 80);
            $t->unsignedInteger('total')->default(1);
            $t->unsignedBigInteger('monitor_id')->nullable();
            $t->string('monitor')->nullable();
            $t->boolean('agent');
            $t->boolean('test');
            $t->string('result', 16);
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_history');
        Schema::dropIfExists('alert_windows');
        Schema::table('deliveries', function (Blueprint $t) {
            $t->dropIndex(['due']);
            $t->dropColumn(['due', 'batches', 'processing']);
        });
        Schema::table('issues', function (Blueprint $t) {
            $t->dropIndex(['escalate_due']);
            $t->dropColumn('escalate_due');
        });
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['digest_minutes', 'unclaimed_minutes']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['quiet_start', 'quiet_end']));
    }
};
