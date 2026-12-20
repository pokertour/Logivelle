<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('suspended')->default(false);
            $t->unsignedBigInteger('session_version')->default(0);
        });
        Schema::table('projects', fn (Blueprint $t) => $t->boolean('paused')->default(false));
        Schema::table('invitations', function (Blueprint $t) {
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('role')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('project_id');
            $t->dropColumn('role');
        });
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('paused'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['suspended','session_version']));
    }
};
