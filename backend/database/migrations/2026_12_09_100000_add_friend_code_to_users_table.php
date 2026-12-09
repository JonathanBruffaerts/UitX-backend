<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('friend_code', 9)->nullable()->unique()->after('name');
        });

        // Bestaande gebruikers krijgen ook een code. Nieuwe krijgen er een in het User-model.
        foreach (DB::table('users')->whereNull('friend_code')->pluck('id') as $id) {
            DB::table('users')->where('id', $id)->update(['friend_code' => User::newFriendCode()]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['friend_code']);
            $table->dropColumn('friend_code');
        });
    }
};
