<?php

namespace Database\Seeders;

use App\Models\EventCache;
use App\Models\User;
use Illuminate\Database\Seeder;

// Voor de demo van de pushmeldingen. NIET in DatabaseSeeder, apart:
// php artisan db:seed --class=PushDemoSeeder en dan php artisan events:send-notifications
// => de push na het event (gisteren gedaan). Opnieuw draaien zet de demo terug klaar.
// sneller, zonder seeden: php artisan events:test-push jouw@mail.be
class PushDemoSeeder extends Seeder
{
    public function run(): void
    {
        $me = User::where('friend_code', 'UITX-TEST')->first();
        // een echt event als basis, zodat de detailpagina alles heeft (foto, locatie, prijs, ...)
        $base = EventCache::where('event_id', 'not like', 'demo-%')->orderBy('event_id')->first();

        if (! $me || ! $base) {
            $this->command?->warn('Geen testgebruiker (UITX-TEST) of geen events in de cache: eerst php artisan db:seed.');

            return;
        }

        if (! $me->expo_push_token) {
            $this->command?->warn('UITX-TEST heeft nog geen push-token: log in op de gsm en zet meldingen aan, anders komt er niks.');
        }

        // de push komt pas 12 uur na het einde, dus net iets langer geleden gedaan
        $events = [
            'demo-na-event' => ['Demo: na het event', now()->subHours(15), now()->subHours(13)],
        ];

        foreach ($events as $eventId => [$title, $start, $end]) {
            $dates = ['startDate' => $start->toIso8601String(), 'endDate' => $end->toIso8601String()];

            EventCache::updateOrCreate(['event_id' => $eventId], [
                'title' => $title,
                'location_name' => $base->location_name,
                'address' => $base->address,
                'city' => $base->city,
                'start_date' => $start,
                'latitude' => $base->latitude,
                'longitude' => $base->longitude,
                // zelfde datums in de payload, anders zet events:refresh-dates ze terug
                'payload' => array_merge($base->payload, $dates, [
                    'name' => ['nl' => $title],
                    'calendarType' => 'single',
                    'subEvent' => [array_merge(['id' => 0], $dates, ['@type' => 'Event'])],
                ]),
                'cached_at' => now(),
            ]);

            // alles terug op nul, anders is de push al eens gestuurd en komt ze nie meer
            $me->userEvents()->updateOrCreate(['event_id' => $eventId], [
                'is_going' => true,
                'checked_in' => false,
                'rating' => null,
                'day_before_notified_at' => null,
                'checkin_notified_at' => null,
                'review_notified_at' => null,
            ]);
        }
    }
}
