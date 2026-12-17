<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['exp.host/*' => Http::response(['data' => ['status' => 'ok']])]);
    $this->travelTo(Carbon::parse('2026-12-11 12:00'));
});

test('the push after the event comes 12 hours after the end, not after the start', function () {
    // festival van 3 dagen: vrijdag 12/12 tot zondag 14/12 om 23u
    $entry = goingWithToken(eventFromTo('festival', now()->addDay()->setTime(18, 0), now()->addDays(3)->setTime(23, 0)));

    // zaterdag: nog bezig
    $this->travelTo(Carbon::parse('2026-12-13 20:00'));
    $this->artisan('events:send-notifications')->assertSuccessful();
    expect(sentPushTitles())->not->toContain('Was je er?');

    // maandag 11u: 12 uur na het einde
    $this->travelTo(Carbon::parse('2026-12-15 11:00'));
    $this->artisan('events:send-notifications')->assertSuccessful();
    expect(sentPushTitles())->toContain('Was je er?')
        ->and($entry->fresh()->review_notified_at)->not->toBeNull();
});

test('the push after the event has the na_event category and data', function () {
    goingWithToken(eventFromTo('gisteren', now()->subDay()->setTime(20, 0), now()->subDay()->setTime(23, 0)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    Http::assertSent(fn ($request) => $request['title'] === 'Was je er?'
        && $request['body'] === 'Hoe was Festival? Laat het weten.'
        && $request['data'] === ['type' => 'na_event', 'event_id' => 'gisteren']
        && $request['categoryId'] === 'na_event');
});

test('no push after the event when it ended only 6 hours ago', function () {
    $entry = goingWithToken(eventFromTo('vanochtend', now()->subHours(8), now()->subHours(6)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe([])
        ->and($entry->fresh()->review_notified_at)->toBeNull();
});

test('no push after the event when it ended more than 3 days ago', function () {
    goingWithToken(eventFromTo('lang-geleden', now()->subDays(4), now()->subDays(4)->addHours(2)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe([]);
});

test('the push after the event comes only once', function () {
    goingWithToken(eventFromTo('gisteren', now()->subDay()->setTime(20, 0), now()->subDay()->setTime(23, 0)));

    $this->artisan('events:send-notifications')->assertSuccessful();
    $this->travel(15)->minutes();
    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe(['Was je er?']);
});

test('no push after the event when there is already a rating', function () {
    $entry = goingWithToken(eventFromTo('gisteren', now()->subDay()->setTime(20, 0), now()->subDay()->setTime(23, 0)));
    $entry->update(['checked_in' => true, 'rating' => 4]);

    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe([]);
});

test('there is no check-in push at the start anymore', function () {
    goingWithToken(eventFromTo('nu', now()->subHour(), now()->addHours(2)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe([]);
});

test('morgen is het zover only comes for an event of tomorrow', function () {
    // nu is het 11/12 om 12u
    goingWithToken(eventFromTo('in-2-uur', now()->addHours(2), now()->addHours(4)));
    goingWithToken(eventFromTo('vanavond', now()->setTime(22, 0), now()->setTime(23, 0)));
    $tomorrow = goingWithToken(eventFromTo('morgen', now()->addDay()->setTime(10, 0), now()->addDay()->setTime(12, 0)));

    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe(['Morgen is het zover!'])
        ->and($tomorrow->fresh()->day_before_notified_at)->not->toBeNull();
    // de herinnering heeft geen knoppen
    Http::assertSent(fn ($request) => ! isset($request['categoryId']));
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

test('test-push sends the push after the event for my last going event', function () {
    $old = goingWithToken(eventFromTo('oud', now()->addDays(2), now()->addDays(2)->addHours(2)));
    $this->travel(1)->minutes();
    $old->user->userEvents()->create(['event_id' => eventFromTo('nieuw', now()->addWeek(), now()->addWeek()->addHours(2))->event_id, 'is_going' => true]);

    $this->artisan('events:test-push', ['email' => $old->user->email])
        ->expectsOutputToContain('Push gestuurd')
        ->assertSuccessful();

    Http::assertSent(fn ($request) => $request['data'] === ['type' => 'na_event', 'event_id' => 'nieuw'] && $request['categoryId'] === 'na_event');
    expect($old->user->userEvents()->whereNotNull('review_notified_at')->count())->toBe(0);
});

test('test-push takes the first event when I go nowhere', function () {
    eventFromTo('later', now()->addWeek(), now()->addWeek()->addHours(2));
    eventFromTo('eerst', now()->addDay(), now()->addDay()->addHours(2));
    $user = User::factory()->create(['expo_push_token' => 'ExponentPushToken[abcdefghijklmnop]']);

    $this->artisan('events:test-push', ['email' => $user->email])->assertSuccessful();

    Http::assertSent(fn ($request) => $request['data']['event_id'] === 'eerst');
});

test('test-push fails for an unknown email or without a push token', function () {
    $user = User::factory()->create();

    $this->artisan('events:test-push', ['email' => 'niemand@test.be'])->expectsOutputToContain('Geen gebruiker')->assertFailed();
    $this->artisan('events:test-push', ['email' => $user->email])->expectsOutputToContain('geen push-token')->assertFailed();
    Http::assertNothingSent();
});
