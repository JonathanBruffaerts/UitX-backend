<?php

use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a new user event gets a created_at', function () {
    $user = User::factory()->create();

    $entry = UserEvent::create(['user_id' => $user->id, 'event_id' => 'abc', 'is_saved' => true]);

    expect($entry->fresh()->created_at)->not->toBeNull();
});
