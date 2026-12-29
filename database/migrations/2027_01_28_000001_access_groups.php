<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->unsignedInteger('revision')->default(1);
        });
        foreach (['users' => 'user_id', 'projects' => 'project_id'] as $table => $field) {
            Schema::create('access_group_'.$table, function (Blueprint $t) use ($table, $field) {
                $t->foreignId('group_id')->constrained('access_groups')->cascadeOnDelete();
                $t->foreignId($field)->constrained($table)->cascadeOnDelete();
                if ($table === 'projects') {
                    $t->string('role', 20);
                }
                $t->primary(['group_id', $field]);
                $t->index($field);
            });
        }
        Schema::create('invitation_projects', function (Blueprint $t) {
            $t->foreignId('invitation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->primary(['invitation_id', 'project_id']);
        });
    }

    public function down(): void
    {
        foreach (['invitation_projects', 'access_group_users', 'access_group_projects', 'access_groups'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
