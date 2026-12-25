<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['field_ip', 'field_user'] as $field) {
            $name = "events_{$field}_window";
            if (!Schema::hasIndex('events', $name)) {
                $where = in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true) ? " WHERE $field IS NOT NULL" : '';
                DB::statement("CREATE INDEX $name ON events ($field, received, id)$where");
            }
            if (Schema::hasIndex('events', "events_{$field}_index")) {
                Schema::table('events', fn ($t) => $t->dropIndex([$field]));
            }
        }
    }

    public function down(): void
    {
        foreach (['field_ip', 'field_user'] as $field) {
            Schema::table('events', fn ($t) => $t->index($field));
            Schema::table('events', fn ($t) => $t->dropIndex("events_{$field}_window"));
        }
    }
};
