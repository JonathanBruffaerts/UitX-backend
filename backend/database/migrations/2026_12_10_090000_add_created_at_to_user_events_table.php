<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_events', function (Blueprint $table) {
            $table->timestamp('created_at')->nullable();
        });

        // oude rijen krijgen gwn hun updated_at
        DB::table('user_events')->update(['created_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('user_events', function (Blueprint $table) {
            $table->dropColumn('created_at');
        });
    }
};
