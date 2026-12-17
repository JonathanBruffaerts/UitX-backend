<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// elke 15 min de pushmeldingen, MAAR da draait nie vanzelf: lokaal `php artisan schedule:work` in een apart venster
// (composer dev start da ook nie). 1 keer testen: `php artisan events:send-notifications`
// op render roept cron-job.org elke 15 min POST /api/cron/run op, die draait de 2 commandos zelf (zonder schedule:run)
Schedule::command('events:send-notifications')->everyFifteenMinutes();

// elke nacht de datums van expo's en events met meer datums verzetten naar de eerstvolgende datum.
// om 3u en nie om middernacht: een expo die om 00:00 begint zou anders midden in de nacht een check-in push geven
Schedule::command('events:refresh-dates')->dailyAt('03:00');

// admin aan of uit zetten voor het dashboard: `php artisan user:admin jan@test.be` (of met --uit om het af te zetten)
Artisan::command('user:admin {email} {--uit}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("Geen gebruiker met e-mail {$email}.");

        return 1;
    }

    // forceFill: is_admin staat bewust nie in Fillable
    $user->forceFill(['is_admin' => ! $this->option('uit')])->save();
    $this->info($user->name.($user->is_admin ? ' is nu admin.' : ' is geen admin meer.'));
})->purpose('Admin aan of uit zetten voor het dashboard');

// render start dit bij elke start: enkel de 1e keer seeden, anders komen de testgebruikers er dubbel in
Artisan::command('db:seed-once', function () {
    if (User::exists()) {
        $this->info('Er staan al gebruikers in, niet geseed.');

        return;
    }

    $this->call('db:seed', ['--force' => true]);
})->purpose('Seeden als de database nog leeg is');
