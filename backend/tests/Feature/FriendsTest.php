<?php

use App\Models\User;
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
