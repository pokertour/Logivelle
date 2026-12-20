<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $t) {
            $t->string('policy')->default('manual');
            $t->unsignedTinyInteger('weekday')->default(7);
            $t->unsignedTinyInteger('hour')->default(3);
            $t->boolean('updater')->default(false);
            $t->foreignId('dedicated_to')->nullable()->constrained('projects')->nullOnDelete();
        });
        Schema::table('agent_routes', function (Blueprint $t) {
            $t->text('health')->nullable();
            $t->unsignedInteger('generation')->default(0);
            $t->unsignedInteger('probe')->default(0);
        });
        Schema::create('agent_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $t->string('kind');
            $t->string('target')->nullable();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->string('state')->default('queued');
            $t->timestamps();
            $t->index(['agent_id', 'state']);
        });
        Schema::create('agent_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('agent_jobs')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_alerts');
        Schema::dropIfExists('agent_jobs');
        Schema::table('agent_routes', fn (Blueprint $t) => $t->dropColumn(['health', 'generation', 'probe']));
        Schema::table('agents', function (Blueprint $t) {
            $t->dropConstrainedForeignId('dedicated_to');
            $t->dropColumn(['policy', 'weekday', 'hour', 'updater']);
        });
    }
};
