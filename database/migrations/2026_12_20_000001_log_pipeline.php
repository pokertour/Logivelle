<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parsers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('definition');
            $t->unique(['project_id', 'name']);
        });
        Schema::create('parser_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parser_id')->constrained()->cascadeOnDelete();
            $t->text('definition');
            $t->timestamp('created_at');
        });
        Schema::table('streams', function (Blueprint $t) {
            $t->foreignId('parser_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('retention_hours')->nullable();
        });
        Schema::create('destinations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('driver');
            $t->text('settings');
            $t->unique(['project_id', 'name']);
        });
        Schema::table('projects', function (Blueprint $t) {
            $t->unsignedBigInteger('destination_id')->nullable();
            $t->timestamp('archive_failure')->nullable();
        });
        Schema::create('log_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stream_id')->constrained();
            $t->foreignId('destination_id')->nullable()->constrained();
            $t->string('path')->unique();
            $t->string('checksum', 64);
            $t->binary('body')->nullable();
            $t->unsignedInteger('bytes');
            $t->timestamp('created_at');
            $t->boolean('ready')->default(false);
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            DB::statement('ALTER TABLE log_blocks MODIFY body LONGBLOB NULL');
        }
        Schema::table('events', function (Blueprint $t) {
            $t->foreignId('block_id')->nullable()->constrained('log_blocks');
            $t->unsignedInteger('wire_bytes')->nullable();
            $t->unsignedInteger('json_bytes')->nullable();
            $t->string('parse_state', 12)->nullable();
            $t->index(['block_id', 'received']);
        });
    }

    public function down(): void
    {
        if (DB::table('log_blocks')->exists()) {
            throw new RuntimeException('Restore archived payloads before rolling back.');
        }
        Schema::table('events', function (Blueprint $t) {
            $t->dropIndex(['block_id', 'received']);
            $t->dropConstrainedForeignId('block_id');
            $t->dropColumn(['wire_bytes', 'json_bytes', 'parse_state']);
        });
        Schema::dropIfExists('log_blocks');
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['destination_id', 'archive_failure']));
        Schema::dropIfExists('destinations');
        Schema::table('streams', function (Blueprint $t) {
            $t->dropConstrainedForeignId('parser_id');
            $t->dropColumn('retention_hours');
        });
        Schema::dropIfExists('parser_versions');
        Schema::dropIfExists('parsers');
    }
};
