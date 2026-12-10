<?php

use App\Models\EventCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.uitdatabank.client_id' => 'test-client-id']);
    $this->travelTo(Carbon::parse('2026-12-09 15:00'));
});

// Bewaart de events zoals de app ze ophaalt (via de Search API).
function storeFromPubliq(array $events): void
{
    Http::fake(['*' => Http::response(publiqPage($events))]);
    test()->getJson('/api/events')->assertOk();
}

function startOf(string $eventId): string
{
    return EventCache::find($eventId)->start_date->toIso8601String();
}

test('a periodic event moves to today every day', function () {
    // zoals een expo in de echte data: periodic, geen subEvent
    storeFromPubliq([publiqEvent('expo', [
        'calendarType' => 'periodic',
        'startDate' => '2026-11-18T10:00:00+01:00',
        'endDate' => '2027-01-31T18:00:00+01:00',
        'subEvent' => [],
    ])]);
    expect(startOf('expo'))->toBe('2026-12-09T10:00:00+01:00');

    $this->travelTo(Carbon::parse('2026-12-20 03:00'));
    $this->artisan('events:refresh-dates')->expectsOutput('1 datums aangepast.')->assertSuccessful();

    expect(startOf('expo'))->toBe('2026-12-20T10:00:00+01:00');
});

test('an event with sub events moves to the next sub event that is not over', function () {
    storeFromPubliq([publiqEvent('reeks', [
        'calendarType' => 'multiple',
        'startDate' => '2026-12-12T11:00:00+01:00',
        'endDate' => '2027-02-13T12:30:00+01:00',
        'subEvent' => [
            ['id' => 0, 'startDate' => '2026-12-12T11:00:00+01:00', 'endDate' => '2026-12-12T12:30:00+01:00', '@type' => 'Event'],
            ['id' => 1, 'startDate' => '2027-01-23T11:00:00+01:00', 'endDate' => '2027-01-23T12:30:00+01:00', '@type' => 'Event'],
            ['id' => 2, 'startDate' => '2027-02-13T11:00:00+01:00', 'endDate' => '2027-02-13T12:30:00+01:00', '@type' => 'Event'],
        ],
    ])]);
    expect(startOf('reeks'))->toBe('2026-12-12T11:00:00+01:00');

    // de eerste is gedaan
    $this->travelTo(Carbon::parse('2026-12-12 13:00'));
    $this->artisan('events:refresh-dates')->assertSuccessful();
    expect(startOf('reeks'))->toBe('2027-01-23T11:00:00+01:00');

    // alles gedaan: de laatste, nie vandaag
    $this->travelTo(Carbon::parse('2027-02-20 03:00'));
    $this->artisan('events:refresh-dates')->assertSuccessful();
    expect(startOf('reeks'))->toBe('2027-02-13T11:00:00+01:00')
        ->and(EventCache::find('reeks')->isOver())->toBeTrue();
});

test('a periodic event that is over keeps its own start, not today', function () {
    storeFromPubliq([publiqEvent('oude-expo', [
        'calendarType' => 'periodic',
        'startDate' => '2026-11-18T00:00:00+01:00',
        'endDate' => '2026-12-11T23:59:59+01:00',
        'subEvent' => [],
    ])]);

    $this->travelTo(Carbon::parse('2026-12-15 03:00'));
    $this->artisan('events:refresh-dates')->assertSuccessful();

    expect(startOf('oude-expo'))->toBe('2026-11-18T00:00:00+01:00');
});

test('a permanent event and an event that did not change stay the same', function () {
    $permanent = publiqEvent('permanent', ['calendarType' => 'permanent']);
    unset($permanent['startDate'], $permanent['endDate'], $permanent['subEvent']);
    storeFromPubliq([$permanent, publiqEvent('concert')]);

    $this->artisan('events:refresh-dates')->expectsOutput('0 datums aangepast.')->assertSuccessful();

    expect(EventCache::find('permanent')->start_date)->toBeNull()
        ->and(startOf('concert'))->toBe('2026-12-10T20:00:00+01:00');
});

test('the refresh runs every night with schedule:work', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('events:refresh-dates')->assertSuccessful();
});
