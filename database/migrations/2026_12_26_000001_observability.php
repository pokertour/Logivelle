<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('issue_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('kind');
            $t->string('monitor')->nullable();
            $t->timestamp('created_at')->index();
            $t->timestamp('read_at')->nullable();
            $t->index(['user_id', 'read_at', 'project_id']);
        });
        Schema::create('ingest_counts', function (Blueprint $t) {
            $t->unsignedBigInteger('stream_id');
            $t->timestamp('hour');
            $t->unsignedSmallInteger('status');
            $t->unsignedBigInteger('hits')->default(0);
            $t->primary(['hour', 'stream_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingest_counts');
        Schema::dropIfExists('notices');
    }
};
