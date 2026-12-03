<?php

namespace App\Services;

use App\Models\EventCache;
use Illuminate\Support\Facades\Http;

class UitdatabankService
{
    public function hasClientId(): bool
    {
        return filled(config('services.uitdatabank.client_id'));
    }

    /**
     * Search API: GET {base_url}/events
     * Haalt komende events met een foto op en bewaart ze in events_cache.
     * Een aanroep = 1 request (limiet publiq: 60.000 per dag).
     */
    public function refresh(): bool
    {
        $response = Http::acceptJson()
            ->withHeaders(['X-Client-Id' => config('services.uitdatabank.client_id')])
            ->get(rtrim(config('services.uitdatabank.base_url'), '/').'/events', [
                'embed' => 'true',
                'q' => 'mediaObjectsCount:[1 TO *]',
                'dateFrom' => now()->toIso8601String(),
                'sort' => ['availableTo' => 'asc'],
                'start' => 0,
                'limit' => 200,
            ]);

        if (! $response->successful()) {
            return false;
        }

        foreach ($response->json('member', []) as $event) {
            $this->store($event);
        }

        return true;
    }

    private function store(array $event): void
    {
        // Geen event zonder id of zonder foto in de cache.
        if (! isset($event['@id']) || empty($event['image'])) {
            return;
        }

        $location = $event['location'] ?? [];
        $address = $location['address']['nl'] ?? $location['address'] ?? [];

        EventCache::updateOrCreate(['event_id' => basename($event['@id'])], [
            'title' => $event['name']['nl'] ?? 'Geen titel',
            'location_name' => $location['name']['nl'] ?? null,
            'address' => trim(($address['streetAddress'] ?? '').', '.($address['postalCode'] ?? '').' '.($address['addressLocality'] ?? ''), ', ') ?: null,
            'city' => $address['addressLocality'] ?? null,
            'start_date' => $event['startDate'] ?? null,
            'latitude' => $location['geo']['latitude'] ?? null,
            'longitude' => $location['geo']['longitude'] ?? null,
            'payload' => $event,
            'cached_at' => now(),
        ]);
    }
}
