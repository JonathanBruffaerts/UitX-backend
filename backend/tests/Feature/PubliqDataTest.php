<?php

use App\Models\Friendship;
use App\Models\User;
use Database\Seeders\EventCacheSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

// Ids uit de EventCacheSeeder.
const WITHOUT_PRICE = '9f1b4c20-8a11-4d3e-9c01-000000000022';
const WITHOUT_TICKET = '9f1b4c20-8a11-4d3e-9c01-000000000023';
const WITHOUT_PHOTO = '9f1b4c20-8a11-4d3e-9c01-000000000024';

beforeEach(function () {
    config(['services.uitdatabank.client_id' => null]);
    $this->seed(EventCacheSeeder::class);
});

test('an event without a photo never shows up', function () {
    $ids = collect([1, 2])->flatMap(fn ($page) => $this->getJson("/api/events?page={$page}")->json('data'))->pluck('event_id');

    expect($ids)->toHaveCount(23)->not->toContain(WITHOUT_PHOTO);
    $this->getJson('/api/events/'.WITHOUT_PHOTO)->assertNotFound();

    DB::table('jury_events')->insert(['event_id' => WITHOUT_PHOTO]);
    expect($this->getJson('/api/events/jury')->json())->toBe([]);
});

test('an event without a photo is not shown in friend events', function () {
    $me = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::create(['requester_id' => $me->id, 'addressee_id' => $friend->id, 'status' => 'accepted']);
    $friend->userEvents()->create(['event_id' => WITHOUT_PHOTO, 'is_going' => true]);
    Sanctum::actingAs($me);

    $this->getJson('/api/friends/events')->assertOk()->assertJsonMissing(['title' => 'Event Zonder Foto']);
    $this->getJson("/api/friends/{$friend->id}/events")->assertOk()->assertJsonMissing(['title' => 'Event Zonder Foto']);
});

test('events without a price or ticket link work', function () {
    $this->getJson('/api/events/'.WITHOUT_PRICE)->assertOk()
        ->assertJsonMissingPath('payload.priceInfo')
        ->assertJsonPath('payload.bookingInfo.url', 'https://www.visit.brussels/nl');

    $this->getJson('/api/events/'.WITHOUT_TICKET)->assertOk()
        ->assertJsonMissingPath('payload.bookingInfo')
        ->assertJsonPath('payload.priceInfo.0.price', 10);
});

test('price filters leave out events without a price', function () {
    $free = $this->getJson('/api/events?free=1')->json('data');
    $cheap = $this->getJson('/api/events?price_max=100&page=2')->assertJsonPath('total', 22)->json('data');

    expect(collect($free)->pluck('event_id'))->not->toContain(WITHOUT_PRICE);
    expect(collect($cheap)->pluck('event_id'))->not->toContain(WITHOUT_PRICE)->toContain(WITHOUT_TICKET);
});

test('filters on coordinates and distance', function () {
    // Flagey. Binnen 1 km: Brussels Short Film Festival en Schilderen met Jongeren.
    $this->getJson('/api/events?coordinates=50.8274,4.3727&distance=1km')->assertOk()->assertJsonPath('total', 2);
    $this->getJson('/api/events?coordinates=50.8274,4.3727&distance=1')->assertJsonPath('total', 2);
    $this->getJson('/api/events?coordinates=50.8274,4.3727&distance=2.1km')->assertJsonPath('total', 4);
    $this->getJson('/api/events?coordinates=51.0543,3.7174&distance=10km')->assertJsonPath('total', 0);
});

test('distance needs valid coordinates', function () {
    $this->getJson('/api/events?distance=10km')->assertUnprocessable()->assertJsonValidationErrors('coordinates');
    $this->getJson('/api/events?coordinates=brussel&distance=10km')->assertUnprocessable();
    $this->getJson('/api/events?coordinates=50.8,4.3&distance=ver')->assertUnprocessable()->assertJsonValidationErrors('distance');
});
