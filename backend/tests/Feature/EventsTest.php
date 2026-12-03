<?php

use App\Models\EventCache;
use App\Models\User;
use App\Services\UitdatabankService;
use Database\Seeders\EventCacheSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function uitdatabankEvent(string $id = 'abc-123'): array
{
    return [
        '@id' => "https://io-test.uitdatabank.be/events/{$id}",
        'name' => ['nl' => 'Echt event'],
        'startDate' => now()->addDay()->toIso8601String(),
        'image' => 'https://images.uitdatabank.be/foto.jpeg',
        'location' => [
            'name' => ['nl' => 'Zaal'],
            'address' => ['nl' => ['streetAddress' => 'Straat 1', 'postalCode' => '1000', 'addressLocality' => 'Brussel']],
            'geo' => ['latitude' => 50.85, 'longitude' => 4.35],
        ],
    ];
}

test('events without a client id come from the cache and never call the uitdatabank', function () {
    config(['services.uitdatabank.client_id' => null]);
    Http::fake();
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events')->assertOk()->assertJsonPath('total', 23);

    Http::assertNothingSent();
});

test('events with a fresh cache do not call the uitdatabank', function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    Http::fake();
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events')->assertOk();

    Http::assertNothingSent();
});

test('events with a client id and a stale cache are refreshed', function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    Http::fake(['*' => Http::response(['member' => [uitdatabankEvent()]])]);
    $this->seed(EventCacheSeeder::class);
    EventCache::query()->update(['cached_at' => now()->subHours(2)]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('abc-123'))->not->toBeNull();
});

test('the service searches with the client id header, embed and only events with a photo', function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    Http::fake(['*' => Http::response(['member' => [uitdatabankEvent()]])]);

    expect(app(UitdatabankService::class)->refresh())->toBeTrue();

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://search-test.uitdatabank.be/events?')
        && $request->hasHeader('X-Client-Id', 'test-client-id')
        && ! $request->hasHeader('X-Api-Key')
        && $request['embed'] === 'true'
        && $request['q'] === 'mediaObjectsCount:[1 TO *]'
        && $request['sort'] === ['availableTo' => 'asc']
        && isset($request['dateFrom'], $request['start'], $request['limit']));
    Http::assertSentCount(1);
    expect(EventCache::find('abc-123'))->toMatchArray(['title' => 'Echt event', 'city' => 'Brussel']);
});

test('the service does not store events without a photo', function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    $withoutPhoto = array_diff_key(uitdatabankEvent('no-photo'), ['image' => true]);
    Http::fake(['*' => Http::response(['member' => [uitdatabankEvent(), $withoutPhoto]])]);

    app(UitdatabankService::class)->refresh();

    expect(EventCache::withoutGlobalScopes()->pluck('event_id')->all())->toBe(['abc-123']);
});

test('an unknown event gives 404 and never calls the uitdatabank', function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    Http::fake();
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events/unknown')->assertNotFound();

    Http::assertNothingSent();
});

test('check-in keeps the row and sets going', function () {
    $this->seed(EventCacheSeeder::class);
    Sanctum::actingAs(User::factory()->create());
    $eventId = EventCache::first()->event_id;

    $this->postJson("/api/events/{$eventId}/check-in")
        ->assertOk()
        ->assertJsonPath('is_going', true)
        ->assertJsonPath('checked_in', true);

    $this->assertDatabaseHas('user_events', ['event_id' => $eventId, 'is_going' => true, 'checked_in' => true]);
});
