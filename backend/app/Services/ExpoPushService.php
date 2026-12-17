<?php

namespace App\Services;

use App\Models\EventCache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExpoPushService
{
    public function send(?string $token, string $title, string $body, array $data = [], ?string $categoryId = null): bool
    {
        if (! $token) {
            return false;
        }

        // token niet volledig in de log, wie de token heeft kan pushes sturen naar die gsm
        Log::info('Sending Expo push', [
            'to' => Str::mask($token, '*', 22),
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);

        // Geen verbinding met Expo: geen push, maar de rest (bv. een vriendverzoek) moet wel lukken.
        // timeout(10): anders wacht een vriendverzoek tot 30 sec als Expo hangt (te traag = ook ConnectionException)
        try {
            $message = [
                'to' => $token,
                'sound' => 'default',
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ];

            // categoryId = de knoppen onder de melding, die registreert de app zelf
            if ($categoryId) {
                $message['categoryId'] = $categoryId;
            }

            $response = Http::acceptJson()->timeout(10)->post('https://exp.host/--/api/v2/push/send', $message);
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful();
    }

    // De melding na het event. Ook voor events:test-push, dus maar op 1 plek.
    // categoryId "na_event": de app hangt daar de 2 knoppen aan
    public function sendAfterEvent(?string $token, EventCache $event): bool
    {
        return $this->send(
            token: $token,
            title: 'Was je er?',
            body: "Hoe was {$event->title}? Laat het weten.",
            data: ['type' => 'na_event', 'event_id' => $event->event_id],
            categoryId: 'na_event'
        );
    }
}
