<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issues', fn (Blueprint $t) => $t->text('summary')->nullable());
    }

    public function down(): void
    {
        DB::table('events')->where('message', '')->update(['message' => DB::raw('(SELECT summary FROM issues WHERE issues.id=events.issue_id)')]);
        Schema::table('issues', fn (Blueprint $t) => $t->dropColumn('summary'));
    }
};
