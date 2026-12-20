<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('instance_options', fn (Blueprint $table) => $table->mediumText('value')->change());
        }
    }

    public function down(): void
    {
        // Keep capacity for existing encrypted settings on rollback.
    }
};
