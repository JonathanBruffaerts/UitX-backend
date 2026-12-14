<?php

use App\Models\EventCache;
use App\Models\User;
use App\Models\UserEvent;
use Database\Seeders\CheckinRatingSeeder;
use Database\Seeders\PushDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// 20 mensen na elkaar (20 id's na elkaar) met hetzelfde event
function twentyEntries(string $eventId, array $state): void
{
    foreach (User::factory()->count(20)->create() as $user) {
        $user->userEvents()->create(array_merge(['event_id' => $eventId], $state));
    }
}

test('the check-in and rating seeder fills a part of the going events that started', function () {
    $this->travelTo(Carbon::parse('2026-12-01 12:00'));
    eventFromTo('voorbij', Carbon::parse('2026-12-05 20:00'), Carbon::parse('2026-12-05 23:00'));
    eventFromTo('expo', Carbon::parse('2026-12-10 10:00'), Carbon::parse('2027-01-31 18:00'));
    eventFromTo('later', Carbon::parse('2026-12-20 20:00'), Carbon::parse('2026-12-20 23:00'));
    twentyEntries('voorbij', ['is_going' => true]);
    twentyEntries('expo', ['is_going' => true]);
    twentyEntries('later', ['is_going' => true]);
    twentyEntries('voorbij', ['is_saved' => true]);
    $before = UserEvent::pluck('updated_at', 'id')->map->toIso8601String();

    $this->travelTo(Carbon::parse('2026-12-10 12:00'));
    $this->seed(CheckinRatingSeeder::class);

    $past = UserEvent::where('event_id', 'voorbij')->where('is_going', true)->get();
    expect($past->where('checked_in', true))->toHaveCount(15)
        ->and($past->whereNotNull('rating'))->toHaveCount(13)
        ->and($past->whereNotNull('rating')->pluck('rating')->unique()->sort()->values()->all())->toBe([1, 2, 3, 4, 5])
        ->and($past->where('checked_in', false)->whereNotNull('rating'))->toHaveCount(0);

    // bezig: wel check-in, nog geen rating. later en alleen bewaard: niks
    $running = UserEvent::where('event_id', 'expo')->get();
    expect($running->where('checked_in', true))->toHaveCount(15)
        ->and($running->whereNotNull('rating'))->toHaveCount(0)
        ->and(UserEvent::where('event_id', 'later')->where('checked_in', true)->count())->toBe(0)
        ->and(UserEvent::where('is_saved', true)->where('checked_in', true)->count())->toBe(0);

    expect(UserEvent::pluck('updated_at', 'id')->map->toIso8601String())->toEqual($before);

    // 2x draaien = exact hetzelfde
    $first = UserEvent::orderBy('id')->get()->toArray();
    $this->seed(CheckinRatingSeeder::class);
    expect(UserEvent::orderBy('id')->get()->toArray())->toBe($first);
});

test('the check-in and rating seeder never changes a real rating', function () {
    $event = eventFromTo('voorbij', now()->subDays(3), now()->subDays(3)->addHours(2));
    $entry = goingWithToken($event);
    $entry->update(['checked_in' => true, 'rating' => 2]);

    $this->seed(CheckinRatingSeeder::class);

    expect($entry->fresh()->rating)->toBe(2);
});

test('the push demo seeder gives a check-in and a rating push for the test user', function () {
    Http::fake(['exp.host/*' => Http::response(['data' => ['status' => 'ok']])]);
    eventFromTo('echt-event', now()->addWeek(), now()->addWeek()->addHours(2));
    $me = User::factory()->create(['friend_code' => 'UITX-TEST', 'expo_push_token' => 'ExponentPushToken[abcdefghijklmnop]']);

    $this->seed(PushDemoSeeder::class);
    // de nachtelijke refresh verzet de demo nie
    $demoDates = EventCache::where('event_id', 'like', 'demo-%')->pluck('start_date', 'event_id');
    $this->artisan('events:refresh-dates')->assertSuccessful();
    expect(EventCache::where('event_id', 'like', 'demo-%')->pluck('start_date', 'event_id'))->toEqual($demoDates);
    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe(['Ben je er al?', 'Hoe was het?']);

    // opnieuw seeden zet de demo terug klaar, zonder dubbels
    $this->seed(PushDemoSeeder::class);
    $this->artisan('events:send-notifications')->assertSuccessful();

    expect(sentPushTitles())->toBe(['Ben je er al?', 'Hoe was het?', 'Ben je er al?', 'Hoe was het?'])
        ->and($me->userEvents()->count())->toBe(2)
        ->and(EventCache::where('event_id', 'like', 'demo-%')->count())->toBe(2);
});

test('the push demo seeder does nothing without the test user', function () {
    eventFromTo('echt-event', now()->addWeek(), now()->addWeek()->addHours(2));

    $this->seed(PushDemoSeeder::class);

    expect(UserEvent::count())->toBe(0)
        ->and(EventCache::count())->toBe(1);
});

test('db:seed-once seeds an empty database only once', function () {
    Http::fake();

    $this->artisan('db:seed-once')->assertSuccessful();
    $users = User::count();
    expect($users)->toBeGreaterThan(0);

    $this->artisan('db:seed-once')->expectsOutput('Er staan al gebruikers in, niet geseed.')->assertSuccessful();
    expect(User::count())->toBe($users);
});
