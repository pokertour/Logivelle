<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void{
        Schema::table('users',function(Blueprint $t){
            $t->foreignId('home_view')->nullable()->constrained('explorer_views')->nullOnDelete();
            $t->text('shortcuts')->nullable();
        });
    }
    public function down():void{
        Schema::table('users',function(Blueprint $t){
            $t->dropConstrainedForeignId('home_view');
            $t->dropColumn('shortcuts');
        });
    }
};
