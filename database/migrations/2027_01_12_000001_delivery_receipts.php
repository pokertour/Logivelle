<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_receipts', function (Blueprint $table) {
            $table->foreignId('route_id')->constrained('agent_routes')->cascadeOnDelete();
            $table->char('delivery_id', 32);
            $table->primary(['route_id', 'delivery_id']);
            $table->char('digest', 64);
            $table->unsignedSmallInteger('accepted')->default(0);
            $table->unsignedSmallInteger('excluded')->default(0);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_receipts');
    }
};
