<?php

use App\Models\EventCache;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\EventCacheSeeder;
use Database\Seeders\JuryEventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Vast op een woensdagmiddag: 'vandaag' (nu + 4 en 5 uur) en 'morgen' botsen dan nooit met het weekend.
    $this->travelTo(now()->next(Carbon::WEDNESDAY)->setTime(12, 0));
    $this->seed(EventCacheSeeder::class);
});

test('every event has a category and empty extras without a token', function () {
    $events = $this->getJson('/api/events')->assertOk()->json('data');

    expect($events)->each->toHaveKeys(['category', 'friends_going', 'my_status']);
    expect(collect($events)->pluck('category')->unique()->sort()->values()->all())
        ->toBe(['concert', 'expo', 'festival', 'film', 'markt', 'nightlife', 'theater', 'workshop']);
    expect($events[0]['friends_going'])->toBe([])->and($events[0]['my_status'])->toBeNull();
});

test('filters by category, free and price', function () {
    $this->getJson('/api/events?category=film,expo')->assertJsonPath('total', 4);
    $this->getJson('/api/events?free=1')->assertOk()->assertJsonCount(4, 'data');
    $this->getJson('/api/events?price_max=5')->assertOk()->assertJsonCount(8, 'data');
    $this->getJson('/api/events?city=Elsene&search=Foto')->assertJsonPath('total', 0);
});

test('a new category also filters in the cache', function () {
    $event = EventCache::orderBy('start_date')->first();
    $event->update(['payload' => [...$event->payload, 'terms' => [['id' => '0.59.0.0.0', 'domain' => 'eventtype']]]]);

    $this->getJson('/api/events?category=sport')->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.event_id', $event->event_id)
        ->assertJsonPath('data.0.category', 'sport');
});

test('filters by when', function () {
    $this->getJson('/api/events?when=today')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/events?when=tomorrow')->assertOk()->assertJsonCount(2, 'data');
    expect($this->getJson('/api/events?when=weekend')->json('data'))->not->toBeEmpty();
    $this->getJson('/api/events?when=all')->assertJsonPath('total', 23);

    $tomorrow = now()->addDay()->toDateString();
    $this->getJson("/api/events?when=date&date_from={$tomorrow}&date_to={$tomorrow}")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/events?when=date&date_from='.now()->toDateString().'&date_to='.$tomorrow)->assertJsonCount(4, 'data');
});

test('city filter and search ignore capitals and search also looks at the city', function () {
    expect($this->getJson('/api/events?city=elsene')->json('total'))->toBeGreaterThan(0);
    expect($this->getJson('/api/events?search=elsene')->json('total'))->toBeGreaterThan(0);
});

test('past events are not shown', function () {
    $this->travelTo(now()->addYear());

    $this->getJson('/api/events')->assertJsonPath('total', 0);
    $this->getJson('/api/events/jury')->assertExactJson([]);
});

test('dates keep their offset', function () {
    expect($this->getJson('/api/events')->json('data.0.start_date'))->toMatch('/T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');
});

test('events are paginated', function () {
    $this->getJson('/api/events?page=2')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('current_page', 2);
});

test('friends going and my status show up with a token', function () {
    $me = User::factory()->create();
    $friend = User::factory()->create(['name' => 'Ahmed', 'avatar_url' => 'https://foto.test/a.png']);
    $stranger = User::factory()->create();
    befriend($me, $friend);
    $eventId = EventCache::orderBy('start_date')->first()->event_id;
    $friend->userEvents()->create(['event_id' => $eventId, 'is_going' => true]);
    $stranger->userEvents()->create(['event_id' => $eventId, 'is_going' => true]);
    $me->userEvents()->create(['event_id' => $eventId, 'is_saved' => true]);
    Sanctum::actingAs($me);

    $this->getJson("/api/events/{$eventId}")->assertOk()
        ->assertJsonPath('friends_going', [['id' => $friend->id, 'name' => 'Ahmed', 'avatar' => 'https://foto.test/a.png']])
        ->assertJsonPath('my_status', 'saved')
        ->assertJsonPath('category', 'nightlife');
    $this->getJson('/api/events')->assertJsonPath('data.0.friends_going.0.name', 'Ahmed');
    $this->getJson('/api/friends/events')->assertJsonPath('0.event.friends_going.0.name', 'Ahmed');
});

test('the jury list is public', function () {
    $this->seed(JuryEventSeeder::class);

    $this->getJson('/api/events/jury')->assertOk()->assertJsonCount(5)->assertJsonStructure(['*' => ['event_id', 'category']]);
});

test('events of a friend need a friendship', function () {
    $me = User::factory()->create();
    $friend = User::factory()->create();
    $stranger = User::factory()->create();
    befriend($friend, $me);
    $eventId = EventCache::first()->event_id;
    $friend->userEvents()->create(['event_id' => $eventId, 'is_going' => true]);
    Sanctum::actingAs($me);

    $this->getJson("/api/friends/{$friend->id}/events")->assertOk()->assertJsonCount(1)->assertJsonPath('0.event.event_id', $eventId);
    $this->getJson("/api/friends/{$stranger->id}/events")->assertForbidden();
});

test('the extras do not cost queries per event', function () {
    $me = User::factory()->create();
    $friend = User::factory()->create();
    befriend($me, $friend);
    $friend->userEvents()->create(['event_id' => EventCache::first()->event_id, 'is_going' => true]);
    Sanctum::actingAs($me);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    // 20 events op de pagina
    $this->getJson('/api/events')->assertOk()->assertJsonCount(20, 'data');

    expect($queries)->toBeLessThan(10);
});

test('saved and going gives is_saved and is_going next to my_status', function () {
    $me = User::factory()->create();
    $eventId = EventCache::orderBy('start_date')->first()->event_id;
    $me->userEvents()->create(['event_id' => $eventId, 'is_saved' => true, 'is_going' => true]);
    Sanctum::actingAs($me);

    $this->getJson("/api/events/{$eventId}")->assertOk()
        ->assertJsonPath('my_status', 'going')
        ->assertJsonPath('is_saved', true)
        ->assertJsonPath('is_going', true);
    $this->getJson('/api/events')->assertJsonPath('data.0.is_saved', true);
});

test('the detail gives my check-in and rating', function () {
    $me = User::factory()->create();
    $eventId = EventCache::orderBy('start_date')->first()->event_id;
    Sanctum::actingAs($me);

    $this->getJson("/api/events/{$eventId}")->assertOk()
        ->assertJsonPath('checked_in', false)
        ->assertJsonPath('rating', null);

    $me->userEvents()->create(['event_id' => $eventId, 'is_going' => true, 'checked_in' => true, 'rating' => 4]);

    $this->getJson("/api/events/{$eventId}")->assertOk()
        ->assertJsonPath('checked_in', true)
        ->assertJsonPath('rating', 4);
});

test('without a token is_saved and is_going are false', function () {
    $this->getJson('/api/events')->assertJsonPath('data.0.is_saved', false)->assertJsonPath('data.0.is_going', false);
});
