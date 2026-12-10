<?php

namespace App\Console\Commands;

use App\Models\UserEvent;
use App\Services\ExpoPushService;
use Illuminate\Console\Command;

class SendEventNotifications extends Command
{
    protected $signature = 'events:send-notifications';

    protected $description = 'Verstuur Expo push-meldingen voor herinneringen, check-ins en ratings';

    public function __construct(private ExpoPushService $push)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $now = now();

        // 1. Herinnering: 1 dag op voorhand (start binnen 24 uur en echt morgen)
        // zonder whereDate kreeg ge "morgen is het zover" voor iets da binnen 2 uur begint
        $tomorrow = $now->copy()->addDay();
        $dayBeforeEvents = UserEvent::query()
            ->where('is_going', true)
            ->whereNull('day_before_notified_at')
            ->whereHas('user', fn ($q) => $q->whereNotNull('expo_push_token'))
            ->whereHas('event', fn ($q) => $q->whereBetween('start_date', [$now, $tomorrow])->whereDate('start_date', $tomorrow))
            ->with(['user', 'event'])
            ->get();

        foreach ($dayBeforeEvents as $entry) {
            $sent = $this->push->send(
                token: $entry->user->expo_push_token,
                title: 'Morgen is het zover!',
                body: "Ga je morgen nog steeds naar {$entry->event->title}?",
                data: ['type' => 'day_before', 'event_id' => $entry->event_id]
            );

            if ($sent) {
                UserEvent::withoutTimestamps(fn () => $entry->update(['day_before_notified_at' => $now]));
            }
        }

        // 2. Check-in: op het moment zelf (begonnen in de afgelopen 2 uur)
        $checkInEvents = UserEvent::query()
            ->where('is_going', true)
            ->where('checked_in', false)
            ->whereNull('checkin_notified_at')
            ->whereHas('user', fn ($q) => $q->whereNotNull('expo_push_token'))
            ->whereHas('event', fn ($q) => $q->whereBetween('start_date', [$now->copy()->subHours(2), $now]))
            ->with(['user', 'event'])
            ->get();

        foreach ($checkInEvents as $entry) {
            $sent = $this->push->send(
                token: $entry->user->expo_push_token,
                title: 'Ben je er al?',
                body: "Check in bij {$entry->event->title} zodat je vrienden zien dat je er bent!",
                data: ['type' => 'check_in', 'event_id' => $entry->event_id]
            );

            if ($sent) {
                UserEvent::withoutTimestamps(fn () => $entry->update(['checkin_notified_at' => $now]));
            }
        }

        // 3. Rating: 1 dag na het EINDE (tussen 24 en 72 uur geleden gedaan), anders komt ze midden in een festival
        // het einde zit in de payload, dus da filteren we na get()
        $reviewEvents = UserEvent::query()
            ->where('is_going', true)
            ->whereNull('rating')
            ->whereNull('review_notified_at')
            ->whereHas('user', fn ($q) => $q->whereNotNull('expo_push_token'))
            ->whereHas('event', fn ($q) => $q->where('start_date', '<', $now->copy()->subDay()))
            ->with(['user', 'event'])
            ->get()
            ->filter(fn ($entry) => $entry->event->endDate()->between($now->copy()->subDays(3), $now->copy()->subDay()));

        foreach ($reviewEvents as $entry) {
            $sent = $this->push->send(
                token: $entry->user->expo_push_token,
                title: 'Hoe was het?',
                body: "Geef {$entry->event->title} een score van 0 tot 5 sterren.",
                data: ['type' => 'rate', 'event_id' => $entry->event_id]
            );

            if ($sent) {
                UserEvent::withoutTimestamps(fn () => $entry->update(['review_notified_at' => $now]));
            }
        }

        $this->info('Push-meldingen verwerkt.');

        return self::SUCCESS;
    }

}
