<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExpoPushService
{
    public function send(?string $token, string $title, string $body, array $data = []): bool
    {
        if (! $token) {
            return false;
        }

        Log::info('Sending Expo push', [
            'to' => $token,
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
