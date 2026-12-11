<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// plan b zolang UiTID er nie is: inloggen met e-mail + wachtwoord
// nullable, want de bestaande gebruikers (en later UiTID) hebben er geen
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->unique()->after('uitid_sub');
            $table->string('password')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        // eerst de unique index, anders zeurt sqlite
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email', 'password']);
        });
    }
};
