<?php

namespace App\Services;

use App\Models\EventCache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class UitdatabankService
{
    public function hasKey(): bool
    {
        return filled(config('services.uitdatabank.key'));
    }

    /**
     * Search API v3: GET {base_url}/events
     * Haalt komende events op en bewaart ze in events_cache.
     */
    public function refresh(): bool
    {
        $response = $this->client()->get($this->searchUrl(), [
            'limit' => 100,
            'dateFrom' => now()->toIso8601String(),
            'sort' => ['startDate' => 'asc'],
        ]);

        if (! $response->successful()) {
            return false;
        }

        foreach ($response->json('member', []) as $event) {
            $this->store($event);
        }

        return true;
    }

    /**
     * Entry API: GET {detail_url}/events/{id}
     */
    public function find(string $eventId): ?EventCache
    {
        $response = $this->client()->get(rtrim(config('services.uitdatabank.detail_url'), '/').'/events/'.$eventId);

        if (! $response->successful()) {
            return null;
        }

        return $this->store($response->json());
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->withHeaders(['X-Api-Key' => config('services.uitdatabank.key')]);
    }

    private function searchUrl(): string
    {
        return rtrim(config('services.uitdatabank.base_url'), '/').'/events';
    }

    private function store(array $event): ?EventCache
    {
        if (! isset($event['@id'])) {
            return null;
        }

        $location = $event['location'] ?? [];
        $address = $location['address']['nl'] ?? $location['address'] ?? [];

        return EventCache::updateOrCreate(['event_id' => basename($event['@id'])], [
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
