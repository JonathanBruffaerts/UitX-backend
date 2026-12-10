<?php

namespace Database\Seeders;

use App\Models\UserEvent;
use Illuminate\Database\Seeder;

// Check-ins en ratings voor de cijfers (check-in en rating komen anders alleen via push).
// NIET in DatabaseSeeder, apart: php artisan db:seed --class=CheckinRatingSeeder
class CheckinRatingSeeder extends Seeder
{
    public function run(): void
    {
        // vast op de id ipv random: 2x draaien geeft exact hetzelfde
        // id % 20: 0-4 nie ingecheckt (25%), 5-19 ingecheckt met deze rating (null = geen rating gegeven)
        $ratings = [null, null, 1, 2, 3, 3, 4, 4, 4, 4, 5, 5, 5, 5, 5];

        $entries = UserEvent::query()
            ->where('is_going', true)
            ->whereHas('event', fn ($q) => $q->where('start_date', '<=', now()))
            ->with('event')
            ->get();

        foreach ($entries as $entry) {
            $roll = $entry->id % 20;

            if ($roll < 5) {
                continue;
            }

            $entry->checked_in = true;

            // rating pas als het gedaan is, en nooit een echte rating overschrijven
            if ($entry->event->isOver() && $entry->rating === null) {
                $entry->rating = $ratings[$roll - 5];
            }

            // updated_at nie aanraken
            UserEvent::withoutTimestamps(fn () => $entry->save());
        }
    }
}
