<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jury_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 100);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jury_events');
    }
};
