<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routing_versions', fn (Blueprint $t) => $t->text('filter_policy')->nullable());
        Schema::create('log_replays', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('state')->index();
            $t->string('mode');
            $t->unsignedInteger('version');
            $t->unsignedInteger('processed')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->longText('manifest');
            $t->text('summary');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_replays');
        Schema::table('routing_versions', fn (Blueprint $t) => $t->dropColumn('filter_policy'));
    }
};
