<?php

use App\Models\EventCache;
use App\Models\Friendship;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Tests gaan nooit naar het internet:
// - phpunit.xml zet een lege client id en een nep-adres (https://uitdatabank.test)
// - preventStrayRequests(): een request zonder Http::fake() geeft een fout
// - tests die publiq nodig hebben gebruiken Http::fake()
pest()->extend(TestCase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');

// Helpers voor alle tests

// Een event zoals de Search API het geeft met embed=true.
function publiqEvent(string $id = 'abc-123', array $extra = []): array
{
    return array_merge([
        '@id' => "https://io.uitdatabank.be/events/{$id}",
        '@type' => 'Event',
        'name' => ['nl' => 'Echt event'],
        'calendarType' => 'single',
        'startDate' => '2026-12-10T20:00:00+01:00',
        'endDate' => '2026-12-10T22:00:00+01:00',
        'subEvent' => [
            ['id' => 0, 'startDate' => '2026-12-10T20:00:00+01:00', 'endDate' => '2026-12-10T22:00:00+01:00', '@type' => 'Event'],
        ],
        'image' => 'https://images.uitdatabank.be/foto.jpeg',
        'mediaObject' => [[
            '@type' => 'schema:ImageObject',
            'contentUrl' => 'https://images.uitdatabank.be/foto.jpeg',
            'thumbnailUrl' => 'https://images.uitdatabank.be/foto.jpeg',
            'copyrightHolder' => 'publiq',
        ]],
        'location' => [
            'name' => ['nl' => 'Zaal'],
            'address' => ['nl' => ['streetAddress' => 'Straat 1', 'postalCode' => '1000', 'addressLocality' => 'Brussel', 'addressCountry' => 'BE']],
            'geo' => ['latitude' => 50.85, 'longitude' => 4.35],
        ],
        'terms' => [['id' => '0.50.4.0.0', 'label' => 'Concert', 'domain' => 'eventtype']],
        'priceInfo' => [['category' => 'base', 'name' => ['nl' => 'Basistarief'], 'price' => 10.0, 'priceCurrency' => 'EUR']],
    ], $extra);
}

// Een pagina zoals de Search API ze geeft.
function publiqPage(array $events, ?int $total = null): array
{
    return [
        '@context' => 'http://www.w3.org/ns/hydra/context.jsonld',
        '@type' => 'PagedCollection',
        'itemsPerPage' => 20,
        'totalItems' => $total ?? count($events),
        'member' => $events,
    ];
}

// De laatste request naar publiq.
function sentToPubliq(): Request
{
    return Http::recorded()->last()[0];
}

// Een vriendschap (of een verzoek met status pending).
function befriend(User $requester, User $addressee, string $status = 'accepted'): void
{
    Friendship::create(['requester_id' => $requester->id, 'addressee_id' => $addressee->id, 'status' => $status]);
}

// Een event van gisteren, met foto (anders staat het nergens).
function pastEvent(): EventCache
{
    return EventCache::create([
        'event_id' => 'past-event',
        'title' => 'Voorbij',
        'start_date' => now()->subDay(),
        'payload' => ['image' => 'https://example.com/a.jpg'],
        'cached_at' => now(),
    ]);
}

// Een event in de cache met foto, start en einde.
function eventFromTo(string $id, Carbon $start, Carbon $end): EventCache
{
    return EventCache::create([
        'event_id' => $id,
        'title' => 'Festival',
        'start_date' => $start,
        'payload' => ['image' => 'https://example.com/a.jpg', 'endDate' => $end->toIso8601String()],
        'cached_at' => now(),
    ]);
}

// Iemand met een push-token die naar het event gaat.
function goingWithToken(EventCache $event): UserEvent
{
    $user = User::factory()->create(['expo_push_token' => 'ExponentPushToken[abcdefghijklmnop]']);

    return $user->userEvents()->create(['event_id' => $event->event_id, 'is_going' => true]);
}

// De titels van de pushes die naar Expo gingen.
function sentPushTitles(): array
{
    return Http::recorded()->map(fn ($record) => $record[0]['title'])->all();
}
