<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_watch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('indicator', 45);
            $table->unique(['project_id', 'kind', 'indicator']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_watch');
    }
};
