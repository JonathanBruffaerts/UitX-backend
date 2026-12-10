<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExpoPushService
{
    public function send(?string $token, string $title, string $body, array $data = []): bool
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
        try {
            $response = Http::acceptJson()->post('https://exp.host/--/api/v2/push/send', [
                'to' => $token,
                'sound' => 'default',
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful();
    }
}
