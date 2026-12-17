<?php

namespace App\Console\Commands;

use App\Models\UserEvent;
use App\Services\ExpoPushService;
use Illuminate\Console\Command;

// Draait elke 15 min via de planner (routes/console.php), maar enkel als `php artisan schedule:work` loopt
// of als cron-job.org POST /api/cron/run oproept (op render).
// 1 keer met de hand: php artisan events:send-notifications
class SendEventNotifications extends Command
{
    protected $signature = 'events:send-notifications';

    protected $description = 'Verstuur Expo push-meldingen: 1 dag op voorhand en 12 uur na het event';

    public function handle(ExpoPushService $push): int
    {
        $now = now();

        // 1. Herinnering: 1 dag op voorhand (start binnen 24 uur en echt morgen)
        // zonder whereDate kreeg ge "morgen is het zover" voor iets da binnen 2 uur begint
        $tomorrow = $now->copy()->addDay();
        $dayBeforeEvents = $this->goingWithPushToken()
            ->whereNull('day_before_notified_at')
            ->whereHas('event', fn ($q) => $q->whereBetween('start_date', [$now, $tomorrow])->whereDate('start_date', $tomorrow))
            ->get();

        foreach ($dayBeforeEvents as $entry) {
            $sent = $push->send(
                token: $entry->user->expo_push_token,
                title: 'Morgen is het zover!',
                body: "Ga je morgen nog steeds naar {$entry->event->title}?",
                data: ['type' => 'day_before', 'event_id' => $entry->event_id]
            );

            if ($sent) {
                UserEvent::withoutTimestamps(fn () => $entry->update(['day_before_notified_at' => $now]));
            }
        }

        // 2. Na het event: 12 uur na het EINDE (de volgende dag), 1 melding met 2 knoppen (was er / niet).
        // tot 3 dagen na het einde: een gemiste run haalt het nog in, maar oude events krijgen niks meer
        // het einde zit in de payload, dus da filteren we na get()
        $afterEvents = $this->goingWithPushToken()
            ->whereNull('rating')
            ->whereNull('review_notified_at')
            ->whereHas('event', fn ($q) => $q->where('start_date', '<', $now->copy()->subHours(12)))
            ->get()
            ->filter(fn ($entry) => $entry->event->endDate()->between($now->copy()->subDays(3), $now->copy()->subHours(12)));

        foreach ($afterEvents as $entry) {
            if ($push->sendAfterEvent($entry->user->expo_push_token, $entry->event)) {
                UserEvent::withoutTimestamps(fn () => $entry->update(['review_notified_at' => $now]));
            }
        }

        $this->info('Push-meldingen verwerkt.');

        return self::SUCCESS;
    }

    // Wie "going" is en een push-token heeft, met de user en het event erbij. Basis voor de 2 soorten.
    private function goingWithPushToken()
    {
        return UserEvent::query()
            ->where('is_going', true)
            ->whereHas('user', fn ($q) => $q->whereNotNull('expo_push_token'))
            ->with(['user', 'event']);
    }
}
