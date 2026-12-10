<?php

use Illuminate\Support\Facades\Schedule;

// elke 15 min de pushmeldingen, MAAR da draait nie vanzelf: lokaal `php artisan schedule:work` in een apart venster
// (composer dev start da ook nie). 1 keer testen: `php artisan events:send-notifications`
Schedule::command('events:send-notifications')->everyFifteenMinutes();

// elke nacht de datums van expo's en events met meer datums verzetten naar de eerstvolgende datum.
// om 3u en nie om middernacht: een expo die om 00:00 begint zou anders midden in de nacht een check-in push geven
Schedule::command('events:refresh-dates')->dailyAt('03:00');
