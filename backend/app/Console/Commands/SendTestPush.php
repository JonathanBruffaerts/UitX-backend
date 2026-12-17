<?php

namespace App\Console\Commands;

use App\Models\EventCache;
use App\Models\User;
use App\Services\ExpoPushService;
use Illuminate\Console\Command;

// Voor de demo: meteen de push na het event, zonder 12 uur te wachten.
// zet review_notified_at nie, dus de echte push komt later nog gewoon
class SendTestPush extends Command
{
    protected $signature = 'events:test-push {email}';

    protected $description = 'Stuur meteen de push na het event naar 1 gebruiker (voor de demo)';

    public function handle(ExpoPushService $push): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error("Geen gebruiker met e-mail {$this->argument('email')}.");

            return self::FAILURE;
        }

        if (! $user->expo_push_token) {
            $this->error("{$user->name} heeft geen push-token: log in op de gsm en zet meldingen aan.");

            return self::FAILURE;
        }

        // het laatste event waar hij naartoe gaat, zonder: gewoon het eerste event
        $event = $user->userEvents()->where('is_going', true)->whereHas('event')->latest('updated_at')->first()?->event
            ?? EventCache::orderBy('start_date')->first();

        if (! $event) {
            $this->error('Geen events in de cache.');

            return self::FAILURE;
        }

        if (! $push->sendAfterEvent($user->expo_push_token, $event)) {
            $this->error('Expo gaf geen ok, kijk in de log.');

            return self::FAILURE;
        }

        $this->info("Push gestuurd naar {$user->name} voor {$event->title}.");

        return self::SUCCESS;
    }
}
