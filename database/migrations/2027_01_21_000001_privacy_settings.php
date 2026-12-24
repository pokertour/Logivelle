<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_settings', function (Blueprint $table) {
            $table->string('scope', 64)->primary();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('settings');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_settings');
    }
};
