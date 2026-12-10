<?php

use App\Models\EventCache;
use App\Models\Friendship;
use App\Models\User;
use Database\Seeders\EventCacheSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('a friend request works when the push service is down', function () {
    Http::fake(fn () => throw new ConnectionException('Expo is niet bereikbaar.'));
    $me = User::factory()->create();
    $friend = User::factory()->create(['expo_push_token' => 'ExponentPushToken[test]']);
    Sanctum::actingAs($me);

    $this->postJson("/api/friends/{$friend->id}")->assertSuccessful();

    Sanctum::actingAs($friend);
    $this->postJson("/api/friends/{$me->id}/accept")->assertSuccessful();
});

test('logout removes the push token', function () {
    $user = User::factory()->create(['expo_push_token' => 'ExponentPushToken[test]']);
    $token = $user->createToken('app')->plainTextToken;

    $this->withToken($token)->postJson('/api/logout')->assertOk();

    expect($user->fresh()->expo_push_token)->toBeNull();
});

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

test('every new user gets a unique friend code', function () {
    $users = User::factory()->count(30)->create();

    expect($users->pluck('friend_code'))->each->toMatch('/^UITX-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}$/');
    expect($users->pluck('friend_code')->unique())->toHaveCount(30);
});

test('a given friend code is kept', function () {
    expect(User::factory()->create(['friend_code' => 'UITX-TEST'])->friend_code)->toBe('UITX-TEST');
});

test('me shows my friend code', function () {
    $me = User::factory()->create();
    Sanctum::actingAs($me);

    $this->getJson('/api/me')->assertOk()->assertJsonPath('friend_code', $me->friend_code);
});

test('search finds users by name without capitals and never yourself', function () {
    $me = User::factory()->create(['name' => 'Ahmed Test']);
    $ahmed = User::factory()->create(['name' => 'Ahmed']);
    User::factory()->create(['name' => 'Fatima']);
    Sanctum::actingAs($me);

    $this->getJson('/api/users?search=ahm')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', ['id' => $ahmed->id, 'name' => 'Ahmed', 'avatar_url' => null, 'relation' => 'none']);
});

test('search finds users by friend code in every spelling', function (string $search) {
    $me = User::factory()->create();
    $friend = User::factory()->create(['friend_code' => 'UITX-4K9P']);
    Sanctum::actingAs($me);

    $this->getJson('/api/users?search='.urlencode($search))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $friend->id);
})->with(['4k9p', '4K9P', 'uitx4k9p', 'uitx-4k9p', 'UITX-4K9P', ' UITX-4K9P ']);

test('a short search gives an empty list', function () {
    Sanctum::actingAs(User::factory()->create());
    User::factory()->create(['name' => 'Ahmed']);

    $this->getJson('/api/users?search=a')->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/users?search=%20%20')->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/users')->assertOk()->assertJsonPath('data', []);
});

test('search does not look at email', function () {
    Sanctum::actingAs(User::factory()->create());
    User::factory()->create(['name' => 'Ahmed', 'email' => 'geheim@example.com']);

    $this->getJson('/api/users?search=geheim')->assertOk()->assertJsonPath('data', []);
});

test('search shows the relation for every user', function () {
    $me = User::factory()->create(['name' => 'Ik']);
    $friend = User::factory()->create(['name' => 'Sam Friend']);
    $sent = User::factory()->create(['name' => 'Sam Sent']);
    $incoming = User::factory()->create(['name' => 'Sam Incoming']);
    $none = User::factory()->create(['name' => 'Sam None']);
    befriend($me, $friend);
    befriend($me, $sent, 'pending');
    befriend($incoming, $me, 'pending');
    Sanctum::actingAs($me);

    $relations = collect($this->getJson('/api/users?search=sam')->json('data'))->pluck('relation', 'id');

    expect($relations->all())->toBe([
        $friend->id => 'friend',
        $incoming->id => 'incoming',
        $none->id => 'none',
        $sent->id => 'sent',
    ]);
});

test('show user gives the card with the relation', function () {
    $me = User::factory()->create();
    $other = User::factory()->create(['name' => 'Hamza', 'avatar_url' => 'h.png']);
    befriend($other, $me, 'pending');
    Sanctum::actingAs($me);

    $this->getJson("/api/users/{$other->id}")->assertOk()
        ->assertExactJson(['id' => $other->id, 'name' => 'Hamza', 'avatar_url' => 'h.png', 'relation' => 'incoming']);
    $this->getJson('/api/users/9999')->assertNotFound();
});

test('send, accept and list a friend request', function () {
    Http::fake();
    $me = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($me);

    $this->postJson("/api/friends/{$other->id}")->assertCreated()->assertJsonPath('status', 'pending');
    $this->postJson("/api/friends/{$other->id}")->assertStatus(409);
    $this->postJson("/api/friends/{$me->id}")->assertStatus(422);

    Sanctum::actingAs($other);
    $this->postJson("/api/friends/{$me->id}")->assertStatus(409);
    $this->postJson("/api/friends/{$me->id}/accept")->assertOk()->assertJsonPath('status', 'accepted');

    $this->getJson('/api/friends')->assertOk()
        ->assertJsonPath('0.status', 'accepted')
        ->assertJsonPath('0.requester', ['id' => $me->id, 'name' => $me->name, 'avatar_url' => null])
        ->assertJsonPath('0.addressee.id', $other->id);
});

test('delete refuses, cancels and removes in both directions', function () {
    $me = User::factory()->create();
    $incoming = User::factory()->create();
    $sent = User::factory()->create();
    $friend = User::factory()->create();
    befriend($incoming, $me, 'pending');
    befriend($me, $sent, 'pending');
    befriend($friend, $me);
    Sanctum::actingAs($me);

    $this->deleteJson("/api/friends/{$incoming->id}")->assertOk();
    $this->deleteJson("/api/friends/{$sent->id}")->assertOk();
    $this->deleteJson("/api/friends/{$friend->id}")->assertOk();
    $this->deleteJson("/api/friends/{$friend->id}")->assertNotFound();

    expect(Friendship::count())->toBe(0);
});

test('friends events only show upcoming events', function () {
    $this->seed(EventCacheSeeder::class);
    $me = User::factory()->create();
    $friend = User::factory()->create();
    befriend($me, $friend);
    $upcoming = EventCache::orderBy('start_date')->first()->event_id;
    $friend->userEvents()->create(['event_id' => $upcoming, 'is_going' => true]);
    $friend->userEvents()->create(['event_id' => pastEvent()->event_id, 'is_going' => true]);
    Sanctum::actingAs($me);

    $this->getJson('/api/friends/events')->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.event_id', $upcoming)
        ->assertJsonPath('0.user.id', $friend->id);
    $this->getJson("/api/friends/{$friend->id}/events")->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.event.event_id', $upcoming);
});

test('events of someone who is not your friend are forbidden', function () {
    $me = User::factory()->create();
    $stranger = User::factory()->create();
    $pending = User::factory()->create();
    befriend($me, $pending, 'pending');
    Sanctum::actingAs($me);

    $this->getJson("/api/friends/{$stranger->id}/events")->assertForbidden();
    $this->getJson("/api/friends/{$pending->id}/events")->assertForbidden();
});

test('search as an array gives 422, not 500', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/users?search[]=x')->assertUnprocessable()->assertJsonValidationErrors('search');
});
