<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn (Blueprint $t) => $t->unsignedInteger('routing_version')->default(0));
        Schema::create('routing_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->longText('definition');
            $t->text('hits');
            $t->timestamp('created_at');
            $t->unique(['stream_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routing_versions');
        Schema::table('streams', fn (Blueprint $t) => $t->dropColumn('routing_version'));
    }
};
