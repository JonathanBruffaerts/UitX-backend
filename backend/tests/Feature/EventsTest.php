<?php

use App\Models\EventCache;
use App\Models\User;
use Database\Seeders\EventCacheSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    $this->travelTo(Carbon::parse('2026-12-09 15:00'));
});

test('events without a client id come from the cache and never call the uitdatabank', function () {
    config(['services.uitdatabank.client_id' => null]);
    Http::fake();
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events')->assertOk()->assertJsonPath('total', 23);

    Http::assertNothingSent();
});

test('events are searched live at publiq, around Brussels by default', function () {
    Http::fake(['*' => Http::response(publiqPage([publiqEvent()]))]);

    $this->getJson('/api/events')->assertOk();

    $request = sentToPubliq();
    expect($request->url())->toStartWith('https://uitdatabank.test/events?')
        ->and($request->url())->toContain('dateFrom=2026-12-09T15%3A00%3A00%2B01%3A00')
        ->and($request->hasHeader('X-Client-Id', 'test-client-id'))->toBeTrue()
        ->and($request->hasHeader('X-Api-Key'))->toBeFalse()
        ->and($request->data())->toMatchArray([
            'embed' => 'true',
            'hasMediaObjects' => 'true',
            'childrenOnly' => 'false',
            'minAge' => '12',
            'coordinates' => '50.8511740,4.3386740',
            'distance' => '10km',
            'dateFrom' => '2026-12-09T15:00:00+01:00',
            'sort' => ['availableTo' => 'asc'],
            'start' => '0',
            'limit' => '20',
        ])
        ->and($request->data())->not->toHaveKeys(['q', 'dateTo', 'text', 'price', 'maxPrice']);
});

test('the answer keeps the paginator shape, the order of publiq and the extras', function () {
    Http::fake(['*' => Http::response(publiqPage([publiqEvent('b'), publiqEvent('a')], 45))]);

    $this->getJson('/api/events')->assertOk()
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 20)
        ->assertJsonPath('total', 45)
        ->assertJsonPath('last_page', 3)
        ->assertJsonPath('data.0.event_id', 'b')
        ->assertJsonPath('data.1.event_id', 'a')
        ->assertJsonPath('data.0.category', 'concert')
        ->assertJsonPath('data.0.friends_going', [])
        ->assertJsonPath('data.0.my_status', null);

    expect(EventCache::find('a'))->toMatchArray(['title' => 'Echt event', 'city' => 'Brussel']);
});

test('page 2 asks publiq from result 20', function () {
    Http::fake(['*' => Http::response(publiqPage([publiqEvent()], 45))]);

    $this->getJson('/api/events?page=2')->assertOk()->assertJsonPath('current_page', 2);

    expect(sentToPubliq()['start'])->toBe(20);
});

test('region all searches in the whole of Belgium', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?region=all')->assertOk();

    expect(sentToPubliq()->data())->not->toHaveKeys(['coordinates', 'distance']);
});

test('a city searches on the municipality or the postal code, not around Brussels', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?city=Gent');
    expect(sentToPubliq()['q'])->toBe('address.\*.addressLocality:"Gent"')
        ->and(sentToPubliq()->data())->not->toHaveKeys(['coordinates', 'postalCode']);

    $this->getJson('/api/events?city=9000');
    expect(sentToPubliq()['postalCode'])->toBe('9000')
        ->and(sentToPubliq()->data())->not->toHaveKeys(['coordinates', 'q']);
});

test('coordinates and distance go to publiq', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?coordinates=51.05,3.72&distance=5');

    expect(sentToPubliq()->data())->toMatchArray(['coordinates' => '51.05,3.72', 'distance' => '5km']);
});

test('categories are an OR on the eventtype term ids', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?category=concert,nightlife');
    expect(sentToPubliq()['q'])->toBe('terms.id:(0.50.4.0.0 OR 0.49.0.0.0)');

    $this->getJson('/api/events?category=theater&city=Gent');
    expect(sentToPubliq()['q'])->toBe('terms.id:(0.55.0.0.0 OR 0.54.0.0.0) AND address.\*.addressLocality:"Gent"');

    $this->getJson('/api/events?category=sport,feest');
    expect(sentToPubliq()['q'])->toBe('terms.id:(0.59.0.0.0 OR 0.28.0.0.0 OR 1.50.0.0.0)');
});

test('a search looks in the whole of Belgium, not only around Brussels', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?search=Gent');
    expect(sentToPubliq()['text'])->toBe('Gent')
        ->and(sentToPubliq()->data())->not->toHaveKeys(['coordinates', 'distance']);

    // mijn locatie blijft wel gelden
    $this->getJson('/api/events?search=Gent&coordinates=51.05,3.72&distance=10km');
    expect(sentToPubliq()->data())->toMatchArray(['text' => 'Gent', 'coordinates' => '51.05,3.72', 'distance' => '10km']);
});

test('search, price and free go to publiq', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?search=jazz&price_max=15');
    expect(sentToPubliq()->data())->toMatchArray(['text' => 'jazz', 'maxPrice' => '15']);

    $this->getJson('/api/events?free=1');
    expect(sentToPubliq()['price'])->toBe(0);
});

test('when becomes dateFrom and dateTo in Brussels time', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events?when=today');
    expect(sentToPubliq()->data())->toMatchArray(['dateFrom' => '2026-12-09T15:00:00+01:00', 'dateTo' => '2026-12-09T23:59:59+01:00']);

    $this->getJson('/api/events?when=tomorrow');
    expect(sentToPubliq()->data())->toMatchArray(['dateFrom' => '2026-12-10T00:00:00+01:00', 'dateTo' => '2026-12-10T23:59:59+01:00']);

    $this->getJson('/api/events?when=weekend');
    expect(sentToPubliq()->data())->toMatchArray(['dateFrom' => '2026-12-12T00:00:00+01:00', 'dateTo' => '2026-12-13T23:59:59+01:00']);

    $this->getJson('/api/events?when=month');
    expect(sentToPubliq()->data())->toMatchArray(['dateFrom' => '2026-12-09T15:00:00+01:00', 'dateTo' => '2026-12-31T23:59:59+01:00']);

    $this->getJson('/api/events?when=date&date_from=2026-12-24&date_to=2026-12-24');
    expect(sentToPubliq()->data())->toMatchArray(['dateFrom' => '2026-12-24T00:00:00+01:00', 'dateTo' => '2026-12-24T23:59:59+01:00']);

    $this->getJson('/api/events?when=date&date_from=2026-12-24&date_to=2026-12-26');
    expect(sentToPubliq()['dateTo'])->toBe('2026-12-26T23:59:59+01:00');
});

test('when date needs a valid date_from', function () {
    $this->getJson('/api/events?when=date')->assertUnprocessable()->assertJsonValidationErrors('date_from');
    $this->getJson('/api/events?when=date&date_from=24-12-2026')->assertUnprocessable();
    $this->getJson('/api/events?when=date&date_from=2026-12-24&date_to=2026-12-20')->assertUnprocessable()->assertJsonValidationErrors('date_to');
});

test('the same question goes to publiq only once in 10 minutes', function () {
    Http::fake(['*' => Http::response(publiqPage([publiqEvent()]))]);

    $this->getJson('/api/events?category=concert')->assertJsonPath('total', 1);
    $this->getJson('/api/events?category=concert')->assertJsonPath('total', 1);
    Http::assertSentCount(1);

    $this->getJson('/api/events?category=film');
    Http::assertSentCount(2);

    $this->travel(11)->minutes();
    $this->getJson('/api/events?category=concert');
    Http::assertSentCount(3);
});

test('when publiq fails the events come from the cache', function () {
    Http::fake(['*' => Http::response(['title' => 'Server error'], 500)]);
    $this->seed(EventCacheSeeder::class);

    $this->getJson('/api/events')->assertOk()->assertJsonPath('total', 23);
});

test('events_cache has an index on start_date, so sqlite does not need a temp file to sort', function () {
    expect(Schema::hasIndex('events_cache', ['start_date']))->toBeTrue();
});

test('events without a photo from publiq are not stored or shown', function () {
    $withoutPhoto = array_diff_key(publiqEvent('no-photo'), ['image' => true, 'mediaObject' => true]);
    Http::fake(['*' => Http::response(publiqPage([publiqEvent(), $withoutPhoto]))]);

    $this->getJson('/api/events')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.event_id', 'abc-123');

    expect(EventCache::withoutGlobalScopes()->pluck('event_id')->all())->toBe(['abc-123']);
});

test('an event without Dutch texts takes the first language', function () {
    $french = publiqEvent('french', [
        'name' => ['fr' => 'Heure du conte'],
        'location' => [
            'name' => ['fr' => 'Bibliotheque'],
            'address' => ['en' => ['streetAddress' => 'Avenue 1', 'postalCode' => '1180', 'addressLocality' => 'Uccle', 'addressCountry' => 'BE']],
            'geo' => ['latitude' => 50.8, 'longitude' => 4.33],
        ],
    ]);
    Http::fake(['*' => Http::response(publiqPage([$french]))]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('french'))->toMatchArray([
        'title' => 'Heure du conte',
        'location_name' => 'Bibliotheque',
        'city' => 'Uccle',
        'address' => 'Avenue 1, 1180 Uccle',
    ]);
});

test('an event with more dates gets the next date that is not over', function () {
    $multiple = publiqEvent('multiple', [
        'calendarType' => 'multiple',
        'startDate' => '2026-10-01T20:00:00+02:00',
        'endDate' => '2026-12-20T22:00:00+01:00',
        'subEvent' => [
            ['id' => 0, 'startDate' => '2026-10-01T20:00:00+02:00', 'endDate' => '2026-10-01T22:00:00+02:00'],
            ['id' => 2, 'startDate' => '2026-12-20T20:00:00+01:00', 'endDate' => '2026-12-20T22:00:00+01:00'],
            ['id' => 1, 'startDate' => '2026-12-12T20:00:00+01:00', 'endDate' => '2026-12-12T22:00:00+01:00'],
        ],
    ]);
    Http::fake(['*' => Http::response(publiqPage([$multiple]))]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('multiple')->start_date->toIso8601String())->toBe('2026-12-12T20:00:00+01:00');
    expect(EventCache::find('multiple')->isOver())->toBeFalse();
});

test('a periodic event that already started gets today at its start hour', function () {
    $periodic = publiqEvent('periodic', [
        'calendarType' => 'periodic',
        'startDate' => '2026-11-01T10:00:00+01:00',
        'endDate' => '2027-01-31T18:00:00+01:00',
        'subEvent' => null,
    ]);
    Http::fake(['*' => Http::response(publiqPage([$periodic]))]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('periodic')->start_date->toIso8601String())->toBe('2026-12-09T10:00:00+01:00');
});

test('a permanent event has no date and is never over', function () {
    $permanent = publiqEvent('permanent', ['calendarType' => 'permanent']);
    unset($permanent['startDate'], $permanent['endDate'], $permanent['subEvent']);
    Http::fake(['*' => Http::response(publiqPage([$permanent]))]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('permanent')->start_date)->toBeNull();
    expect(EventCache::find('permanent')->isOver())->toBeFalse();
});

test('times in +00:00 become Brussels time, also for a long sub event that already started', function () {
    // Zoals in de echte data: een lange subEvent die al bezig is, en tijden in +00:00.
    $ongoing = publiqEvent('ongoing', [
        'calendarType' => 'multiple',
        'startDate' => '2026-11-24T09:00:00+00:00',
        'endDate' => '2026-12-20T16:00:00+00:00',
        'subEvent' => [
            ['id' => 0, 'startDate' => '2026-11-24T09:00:00+00:00', 'endDate' => '2026-12-24T16:00:00+00:00'],
            ['id' => 1, 'startDate' => '2026-12-13T12:00:00+00:00', 'endDate' => '2026-12-13T16:00:00+00:00'],
        ],
    ]);
    $utc = publiqEvent('utc', ['subEvent' => [['id' => 0, 'startDate' => '2026-12-12T19:00:00+00:00', 'endDate' => '2026-12-12T21:00:00+00:00']]]);
    Http::fake(['*' => Http::response(publiqPage([$ongoing, $utc]))]);

    $this->getJson('/api/events')->assertOk();

    expect(EventCache::find('ongoing')->start_date->toIso8601String())->toBe('2026-12-09T10:00:00+01:00');
    expect(EventCache::find('utc')->start_date->toIso8601String())->toBe('2026-12-12T20:00:00+01:00');
});

test('an unknown event is fetched at publiq by id and stored', function () {
    Http::fake(['*' => Http::response(publiqPage([publiqEvent('new-one')]))]);

    $this->getJson('/api/events/new-one')->assertOk()->assertJsonPath('event_id', 'new-one')->assertJsonPath('payload.name.nl', 'Echt event');

    expect(sentToPubliq()->data())->toMatchArray(['id' => 'new-one', 'embed' => 'true'])
        ->and(EventCache::find('new-one'))->not->toBeNull();

    $this->getJson('/api/events/new-one')->assertOk();
    Http::assertSentCount(1);
});

test('an event that publiq does not know gives 404', function () {
    Http::fake(['*' => Http::response(publiqPage([]))]);

    $this->getJson('/api/events/unknown')->assertNotFound();
});

test('an unknown event without a client id gives 404 and never calls the uitdatabank', function () {
    config(['services.uitdatabank.client_id' => null]);
    Http::fake();

    $this->getJson('/api/events/unknown')->assertNotFound();

    Http::assertNothingSent();
});

test('the seeder without a client id does not crash and keeps the users', function () {
    config(['services.uitdatabank.client_id' => null]);
    Http::fake();

    $this->seed();

    expect(EventCache::count())->toBe(0)
        ->and(User::where('friend_code', 'UITX-TEST')->exists())->toBeTrue()
        ->and(User::where('name', 'Yasmine')->exists())->toBeTrue();
    Http::assertNothingSent();
});

test('the seeder fetches real events and lets friends go to them', function () {
    $events = collect(range(1, 20))->map(fn ($number) => publiqEvent("event-{$number}"))->all();
    Http::fake(['*' => Http::response(publiqPage($events, 500))]);

    $this->seed();

    Http::assertSentCount(1);
    expect(sentToPubliq()->data())->toMatchArray(['coordinates' => '50.8511740,4.3386740', 'distance' => '10km', 'limit' => '40'])
        ->and(EventCache::count())->toBe(20)
        ->and(User::where('friend_code', 'UITX-TEST')->first()->userEvents()->count())->toBe(4);
    $this->assertDatabaseCount('jury_events', 5);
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

test('a rating without a check-in gives 422', function () {
    $this->seed(EventCacheSeeder::class);
    Sanctum::actingAs(User::factory()->create());
    $eventId = EventCache::first()->event_id;
    $this->postJson("/api/events/{$eventId}/going")->assertCreated();

    $this->postJson("/api/events/{$eventId}/rate", ['rating' => 4])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Je kan pas een score geven als je er was.');

    $this->assertDatabaseHas('user_events', ['event_id' => $eventId, 'rating' => null]);
});

test('a rating of 0 stars gives 422', function () {
    $this->seed(EventCacheSeeder::class);
    Sanctum::actingAs(User::factory()->create());
    $eventId = EventCache::first()->event_id;
    $this->postJson("/api/events/{$eventId}/check-in")->assertOk();

    $this->postJson("/api/events/{$eventId}/rate", ['rating' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('rating');
});

test('an event type outside the 13 categories becomes andere', function () {
    $openDay = publiqEvent('opendeurdag', ['terms' => [['id' => '0.12.0.0.0', 'label' => 'Opendeurdag', 'domain' => 'eventtype']]]);
    Http::fake(['*' => Http::response(publiqPage([$openDay]))]);

    expect($this->getJson('/api/events')->assertOk()->json('data.0.category'))->toBe('andere');
});

test('the 5 new event types get their own category', function (string $termId, string $category) {
    $event = publiqEvent('nieuw', ['terms' => [['id' => $termId, 'domain' => 'eventtype']]]);
    Http::fake(['*' => Http::response(publiqPage([$event]))]);

    expect($this->getJson('/api/events')->assertOk()->json('data.0.category'))->toBe($category);
})->with([
    ['0.3.2.0.0', 'lezing'],
    ['0.7.0.0.0', 'rondleiding'],
    ['0.17.0.0.0', 'rondleiding'],
    ['0.28.0.0.0', 'feest'],
    ['1.50.0.0.0', 'feest'],
    ['0.50.21.0.0', 'spel'],
    ['0.59.0.0.0', 'sport'],
]);

test('the api is throttled per minute', function () {
    config(['services.uitdatabank.client_id' => null]);

    $this->getJson('/api/events')->assertOk()->assertHeader('X-RateLimit-Limit', 240);
});

test('a filter as an array gives 422, not 500', function (string $param) {
    config(['services.uitdatabank.client_id' => null]);

    $this->getJson("/api/events?{$param}[]=x")->assertUnprocessable()->assertJsonValidationErrors($param);
})->with(['search', 'category', 'city', 'when', 'region', 'coordinates', 'distance', 'price_max', 'date_from']);

test('not going anymore keeps the check-in and the rating', function () {
    $this->seed(EventCacheSeeder::class);
    Sanctum::actingAs(User::factory()->create());
    $eventId = EventCache::first()->event_id;
    $this->postJson("/api/events/{$eventId}/check-in")->assertOk();
    $this->postJson("/api/events/{$eventId}/rate", ['rating' => 4])->assertOk();

    $this->deleteJson("/api/events/{$eventId}/going")->assertOk();

    $this->assertDatabaseHas('user_events', ['event_id' => $eventId, 'is_going' => false, 'checked_in' => true, 'rating' => 4]);
    $this->getJson("/api/events/{$eventId}")->assertJsonPath('my_status', null);
});
