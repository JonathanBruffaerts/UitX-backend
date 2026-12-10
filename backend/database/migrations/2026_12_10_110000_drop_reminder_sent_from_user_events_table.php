<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // reminder_sent werd nergens gebruikt, de push gebruikt de *_notified_at kolommen
    public function up(): void
    {
        Schema::table('user_events', function (Blueprint $table) {
            $table->dropColumn('reminder_sent');
        });
    }

    public function down(): void
    {
        Schema::table('user_events', function (Blueprint $table) {
            $table->boolean('reminder_sent')->default(false);
        });
    }
};
