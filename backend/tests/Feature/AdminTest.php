<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a new user is no admin and /me says so', function () {
    $token = $this->postJson('/api/register', ['name' => 'Lotte', 'email' => 'lotte@test.be', 'password' => 'geheim123'])
        ->assertCreated()
        ->json('token');

    $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('is_admin', false);
});

test('nobody can make himself admin via register or PATCH /me', function () {
    $this->postJson('/api/register', ['name' => 'Lotte', 'email' => 'lotte@test.be', 'password' => 'geheim123', 'is_admin' => true])
        ->assertCreated();
    expect(User::first()->is_admin)->toBeFalse();

    $user = User::first();
    $this->actingAs($user)->patchJson('/api/me', ['is_admin' => true])->assertOk();
    expect($user->fresh()->is_admin)->toBeFalse();
});

test('the command turns admin on and off', function () {
    $user = User::factory()->create(['email' => 'lotte@test.be']);

    $this->artisan('user:admin', ['email' => 'lotte@test.be'])->assertSuccessful();
    expect($user->fresh()->is_admin)->toBeTrue();
    $this->actingAs($user->fresh())->getJson('/api/me')->assertJsonPath('is_admin', true);

    $this->artisan('user:admin', ['email' => 'lotte@test.be', '--uit' => true])->assertSuccessful();
    expect($user->fresh()->is_admin)->toBeFalse();
});

test('the command fails for an unknown email', function () {
    $this->artisan('user:admin', ['email' => 'niemand@test.be'])->assertFailed();
});

test('other users never see is_admin', function () {
    $me = User::factory()->create();
    $admin = User::factory()->create(['name' => 'Admin Anna']);
    $admin->forceFill(['is_admin' => true])->save();

    $this->actingAs($me)->getJson("/api/users/{$admin->id}")->assertOk()->assertJsonMissingPath('is_admin');
    $this->actingAs($me)->getJson('/api/users?search=Anna')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Admin Anna')
        ->assertJsonMissingPath('data.0.is_admin');
});
