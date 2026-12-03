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
        'location' => [
            'name' => ['nl' => 'Zaal'],
            'address' => ['nl' => ['streetAddress' => 'Straat 1', 'postalCode' => '1000', 'addressLocality' => 'Brussel']],
        ],
    ];
}

test('events without a key come from the cache and never call the uitdatabank', function () {
    config(['services.uitdatabank.key' => null]);
    Http::fake();
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events')->assertOk()->assertJsonPath('total', 21);

    Http::assertNothingSent();
});

test('events with a fresh cache do not call the uitdatabank', function () {
    config(['services.uitdatabank.key' => 'test-key']);
    Http::fake();
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events')->assertOk();

    Http::assertNothingSent();
});

test('events with a key and a stale cache are refreshed', function () {
    config(['services.uitdatabank.key' => 'test-key']);
    Http::fake(['*' => Http::response(['member' => [uitdatabankEvent()]])]);
    $this->seed(EventCacheSeeder::class);
    EventCache::query()->update(['cached_at' => now()->subHours(2)]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('abc-123'))->not->toBeNull();
});

test('the service searches the events endpoint with the api key and caches the result', function () {
    config(['services.uitdatabank.key' => 'test-key']);
    Http::fake(['*' => Http::response(['member' => [uitdatabankEvent()]])]);

    expect(app(UitdatabankService::class)->refresh())->toBeTrue();

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://search-test.uitdatabank.be/events')
        && $request->hasHeader('X-Api-Key', 'test-key'));
    expect(EventCache::find('abc-123'))->toMatchArray(['title' => 'Echt event', 'city' => 'Brussel']);
});

test('the service fetches one event from the entry api', function () {
    config(['services.uitdatabank.key' => 'test-key']);
    Http::fake(['*' => Http::response(uitdatabankEvent())]);

    expect(app(UitdatabankService::class)->find('abc-123')->title)->toBe('Echt event');

    Http::assertSent(fn ($request) => $request->url() === 'https://io-test.uitdatabank.be/events/abc-123');
});

test('an unknown event without a key gives 404', function () {
    config(['services.uitdatabank.key' => null]);

    $this->getJson('/api/events/unknown')->assertNotFound();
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
