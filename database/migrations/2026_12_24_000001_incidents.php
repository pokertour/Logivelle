<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $t) {
            $t->integer('incident_rank')->default(4);
            $t->integer('resolve_days')->default(0);
        });
        Schema::table('issues', function (Blueprint $t) {
            $t->integer('severity')->default(0);
            $t->string('environment', 80)->nullable();
            $t->timestamp('last_seen')->nullable()->index();
            $t->timestamp('muted_until')->nullable()->index();
            $t->foreignId('assignee')->nullable()->constrained('users')->nullOnDelete();
            $t->string('waiting_release', 150)->nullable();
            $t->boolean('regression')->default(false);
            $t->unsignedBigInteger('resolved_deploy')->nullable();
        });
        DB::table('issues')->orderBy('id')->chunkById(500, function ($rows) {
            DB::transaction(function () use ($rows) {
                foreach ($rows as $issue) {
                    $event = DB::table('events')->where('issue_id', $issue->id)->latest('received')->first(['level', 'environment', 'received']);
                    if ($event) {
                        DB::table('issues')->where('id', $issue->id)->update([
                            'severity' => (int) array_search($event->level, ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'], true),
                            'environment' => $event->environment, 'last_seen' => $event->received,
                        ]);
                    }
                }
            });
        });
        Schema::create('incident_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 40);
            $t->text('note')->nullable();
            $t->timestamp('created_at');
            $t->index(['issue_id', 'id']);
        });
        Schema::create('ticket_connectors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('driver', 16);
            $t->text('settings');
            $t->unique(['project_id', 'driver']);
        });
        Schema::create('incident_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->string('driver', 16);
            $t->string('state', 16);
            $t->string('reference')->nullable();
            $t->text('url')->nullable();
            $t->timestamp('created_at');
            $t->unique(['issue_id', 'driver']);
        });
    }

    public function down(): void
    {
        foreach (['incident_tickets', 'ticket_connectors', 'incident_history'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('issues', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignee');
            $t->dropIndex(['last_seen']);
            $t->dropIndex(['muted_until']);
            $t->dropColumn(['severity', 'environment', 'last_seen', 'muted_until', 'waiting_release', 'regression', 'resolved_deploy']);
        });
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['incident_rank', 'resolve_days']));
    }
};
