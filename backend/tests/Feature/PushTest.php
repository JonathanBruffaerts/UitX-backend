<?php

use App\Models\EventCache;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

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

beforeEach(function () {
    Http::fake(['exp.host/*' => Http::response(['data' => ['status' => 'ok']])]);
    $this->travelTo(Carbon::parse('2026-12-11 12:00'));
});

test('the rating push comes one day after the end, not one day after the start', function () {
    // festival van 3 dagen: vrijdag 12/12 tot zondag 14/12
    $entry = goingWithToken(eventFromTo('festival', now()->addDay()->setTime(18, 0), now()->addDays(3)->setTime(23, 0)));

    // zaterdag: nog bezig, geen rating
    $this->travelTo(Carbon::parse('2026-12-13 20:00'));
    $this->artisan('events:send-notifications')->assertSuccessful();
    expect(sentPushTitles())->not->toContain('Hoe was het?');

    // maandagavond: een dag na het einde
    $this->travelTo(Carbon::parse('2026-12-15 23:30'));
    $this->artisan('events:send-notifications')->assertSuccessful();
    expect(sentPushTitles())->toContain('Hoe was het?')
        ->and($entry->fresh()->review_notified_at)->not->toBeNull();
});

test('morgen is het zover only comes for an event of tomorrow', function () {
    // nu is het 11/12 om 12u
    goingWithToken(eventFromTo('in-2-uur', now()->addHours(2), now()->addHours(4)));
    goingWithToken(eventFromTo('vanavond', now()->setTime(22, 0), now()->setTime(23, 0)));
    $tomorrow = goingWithToken(eventFromTo('morgen', now()->addDay()->setTime(10, 0), now()->addDay()->setTime(12, 0)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe(['Morgen is het zover!'])
        ->and($tomorrow->fresh()->day_before_notified_at)->not->toBeNull();
});

test('a push does not move the event to the top of my events', function () {
    $entry = goingWithToken(eventFromTo('morgen', now()->addDay()->setTime(10, 0), now()->addDay()->setTime(12, 0)));
    $before = $entry->fresh()->updated_at;

    $this->travel(1)->hours();
    $this->artisan('events:send-notifications')->assertSuccessful();

    expect($entry->fresh()->day_before_notified_at)->not->toBeNull()
        ->and($entry->fresh()->updated_at->equalTo($before))->toBeTrue();
});

test('going off and on again does not send the same push twice', function () {
    $entry = goingWithToken(eventFromTo('morgen', now()->addDay()->setTime(10, 0), now()->addDay()->setTime(12, 0)));
    $this->artisan('events:send-notifications')->assertSuccessful();
    Sanctum::actingAs($entry->user);

    $this->deleteJson('/api/events/morgen/going')->assertOk()->assertJsonPath('is_going', false);
    $this->postJson('/api/events/morgen/going')->assertCreated();
    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe(['Morgen is het zover!']);
});

test('the push token is not fully in the log', function () {
    Log::spy();
    goingWithToken(eventFromTo('morgen', now()->addDay()->setTime(10, 0), now()->addDay()->setTime(12, 0)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => $context['to'] === 'ExponentPushToken[abcd*************');
});
