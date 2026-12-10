<?php

use Illuminate\Support\Facades\Schedule;

// elke 15 min de pushmeldingen, MAAR da draait nie vanzelf: lokaal `php artisan schedule:work` in een apart venster
// (composer dev start da ook nie). 1 keer testen: `php artisan events:send-notifications`
Schedule::command('events:send-notifications')->everyFifteenMinutes();
