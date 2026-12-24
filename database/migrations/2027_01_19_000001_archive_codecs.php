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
            $t->string('archive_codec', 8)->default('zstd');
            $t->boolean('repack')->default(false);
            $t->boolean('repack_failed')->default(false);
        });
        Schema::table('log_blocks', fn (Blueprint $t) => $t->string('codec', 8)->default('gzip'));
    }

    public function down(): void
    {
        if (DB::table('log_blocks')->where('codec', '!=', 'gzip')->exists()) {
            throw new RuntimeException('Convert archives to gzip and clean up unreferenced blocks before downgrade.');
        }
        Schema::table('log_blocks', fn (Blueprint $t) => $t->dropColumn('codec'));
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['archive_codec', 'repack', 'repack_failed']));
    }
};
