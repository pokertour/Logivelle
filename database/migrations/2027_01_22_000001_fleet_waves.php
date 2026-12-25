<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $t) {
            $t->string('cohort', 48)->nullable()->index();
            $t->unsignedTinyInteger('wave')->default(1);
            $t->unsignedTinyInteger('window_start')->nullable();
            $t->unsignedTinyInteger('window_hours')->default(1);
        });
        Schema::create('buffer_samples', function (Blueprint $t) {
            $t->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $t->timestamp('sampled')->index();
            $t->unsignedBigInteger('used');
            $t->unsignedBigInteger('capacity');
            $t->primary(['agent_id', 'sampled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_samples');
        Schema::table('agents', function (Blueprint $t) {
            $t->dropIndex(['cohort']);
            $t->dropColumn(['cohort', 'wave', 'window_start', 'window_hours']);
        });
    }
};
