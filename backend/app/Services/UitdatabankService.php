<?php

namespace App\Services;

use App\Models\EventCache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class UitdatabankService
{
    // Brussel: het voorbeeld uit de mail van publiq.
    public const BRUSSELS = ['coordinates' => '50.8511740,4.3386740', 'distance' => '10km'];

    public function hasClientId(): bool
    {
        return filled(config('services.uitdatabank.client_id'));
    }

    /**
     * Search API: GET {base_url}/events met de filters erbij.
     * Bewaart elk event in events_cache en geeft de id's (in de volgorde van publiq) en het totaal terug.
     * Null als publiq faalt. Een aanroep = 1 request (limiet publiq: 60.000 per dag).
     */
    public function search(array $filters, int $start = 0, int $limit = 20): ?array
    {
        // volgorde in array_merge telt: de filters van de app overschrijven de standaard (bv. dateFrom)
        $response = $this->get(array_merge([
            // 'true' als tekst laten staan: een echte true wordt embed=1 in de url, en publiq vraagt embed=true
            'embed' => 'true',
            'hasMediaObjects' => 'true',
            'childrenOnly' => 'false',
            // Geschikt voor 12 jaar of ouder (events voor alle leeftijden blijven).
            'minAge' => 12,
            'dateFrom' => now()->toIso8601String(),
            'sort' => ['availableTo' => 'asc'],
        ], $filters, ['start' => $start, 'limit' => $limit]));

        if (! $response) {
            return null;
        }

        $ids = collect($response->json('member', []))
            ->map(fn ($event) => $this->store($event)?->event_id)
            ->filter()
            ->values()
            ->all();

        return ['ids' => $ids, 'total' => (int) $response->json('totalItems', 0)];
    }

    // Een event dat nog niet in de cache staat, op id (parameter id van de Search API).
    public function find(string $eventId): ?EventCache
    {
        $event = $this->get(['embed' => 'true', 'id' => $eventId])?->json('member.0');

        return $event ? $this->store($event) : null;
    }

    private function get(array $query): ?Response
    {
        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->withHeaders(['X-Client-Id' => config('services.uitdatabank.client_id')])
                ->get(rtrim(config('services.uitdatabank.base_url'), '/').'/events', $query);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? $response : null;
    }

    private function store(array $event): ?EventCache
    {
        // Geen event zonder id of zonder foto in de cache.
        if (! isset($event['@id']) || empty($event['image'])) {
            return null;
        }

        $location = $event['location'] ?? [];
        $address = $this->inDutch($location['address'] ?? []) ?? [];
        $street = $address['streetAddress'] ?? '';
        $postalCode = $address['postalCode'] ?? '';
        $city = $address['addressLocality'] ?? '';
        // bv. "Straat 1, 1000 Brussel". trim haalt de komma en spaties weg als er stukken ontbreken
        $fullAddress = trim("{$street}, {$postalCode} {$city}", ', ');

        return EventCache::updateOrCreate(['event_id' => basename($event['@id'])], [
            'title' => $this->inDutch($event['name'] ?? []) ?? 'Geen titel',
            'location_name' => $this->inDutch($location['name'] ?? []),
            'address' => $fullAddress ?: null,
            'city' => $city ?: null,
            'start_date' => $this->startDate($event),
            'latitude' => $location['geo']['latitude'] ?? null,
            'longitude' => $location['geo']['longitude'] ?? null,
            'payload' => $event,
            'cached_at' => now(),
        ]);
    }

    // Teksten staan per taal (nl, fr, en, ...). Nederlands, anders de eerste taal die er is.
    private function inDutch(array $values): mixed
    {
        return $values['nl'] ?? Arr::first($values);
    }

    // De eerstvolgende datum van het event, in Europe/Brussels (publiq geeft soms +00:00).
    // public want events:refresh-dates rekent er elke dag opnieuw mee
    public function startDate(array $event): ?Carbon
    {
        // single en multiple: de eerste subEvent die nog niet voorbij is, of de laatste als alles voorbij is.
        // periodic: startDate. permanent: geen datum.
        $subEvents = collect($event['subEvent'] ?? [])
            ->filter(fn ($subEvent) => isset($subEvent['startDate']))
            ->sortBy(fn ($subEvent) => strtotime($subEvent['startDate']));

        $next = $subEvents->first(function ($subEvent) {
            $end = $subEvent['endDate'] ?? $subEvent['startDate'];

            return Carbon::parse($end)->isFuture();
        });

        $current = $next ?? $subEvents->last() ?? $event;

        if (! isset($current['startDate'])) {
            return null;
        }

        $start = Carbon::parse($current['startDate'])->setTimezone(config('app.timezone'));
        $isOver = Carbon::parse($current['endDate'] ?? $current['startDate'])->isPast();

        // Al bezig sinds een vorige dag: vandaag, op het uur van de start.
        // nie als het al gedaan is, anders staat een oud event elke dag op vandaag
        if ($start->isBefore(today()) && ! $isOver) {
            return today()->setTimeFrom($start);
        }

        return $start;
    }
}
