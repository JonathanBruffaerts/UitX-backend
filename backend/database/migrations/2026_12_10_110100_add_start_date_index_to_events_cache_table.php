<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // zonder index sorteert sqlite in een temp bestand, en php artisan serve op windows geeft TEMP nie mee
    // => "unable to open database file" (500) bij de terugval. met de index moet er nie gesorteerd worden
    public function up(): void
    {
        Schema::table('events_cache', function (Blueprint $table) {
            $table->index('start_date');
        });
    }

    public function down(): void
    {
        Schema::table('events_cache', function (Blueprint $table) {
            $table->dropIndex(['start_date']);
        });
    }
};
