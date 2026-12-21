<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('explorer_favorites', function (Blueprint $table) {
            $table->foreignId('view_id')->constrained('explorer_views')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'view_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('explorer_favorites');
    }
};
