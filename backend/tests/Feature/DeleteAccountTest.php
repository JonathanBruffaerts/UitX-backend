<?php

use App\Models\Friendship;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('delete account removes the user, friends, events, tokens and photo', function () {
    Storage::fake('public');
    $user = User::factory()->create(['avatar_url' => UploadedFile::fake()->image('foto.jpg')->store('avatars', 'public')]);
    $friend = User::factory()->create();
    Friendship::create(['requester_id' => $user->id, 'addressee_id' => $friend->id, 'status' => 'accepted']);
    UserEvent::create(['user_id' => $user->id, 'event_id' => 'abc', 'is_going' => true]);
    $token = $user->createToken('app')->plainTextToken;
    $path = $user->getRawOriginal('avatar_url');

    $this->withToken($token)->deleteJson('/api/me')->assertOk();

    expect(User::find($user->id))->toBeNull()
        ->and(User::find($friend->id))->not->toBeNull()
        ->and(Friendship::count())->toBe(0)
        ->and(UserEvent::where('user_id', $user->id)->count())->toBe(0)
        ->and($user->tokens()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

test('delete account needs a login', function () {
    $this->deleteJson('/api/me')->assertUnauthorized();
});
