<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', fn (Blueprint $t) => $t->text('native_rules')->nullable());
        Schema::table('events', function (Blueprint $t) {
            foreach (['field_ip', 'field_user', 'field_category'] as $field) {
                $t->string($field)->nullable()->index();
            }
            $t->string('original_level', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $t) {
            foreach (['field_ip', 'field_user', 'field_category'] as $field) {
                $t->dropIndex([$field]);
            }
            $t->dropColumn(['field_ip', 'field_user', 'field_category', 'original_level']);
        });
        Schema::table('streams', fn (Blueprint $t) => $t->dropColumn('native_rules'));
    }
};
