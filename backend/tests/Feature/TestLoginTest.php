<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('test login gives a token for the seed user', function () {
    User::factory()->create(['email' => 'test@example.com']);

    $token = $this->postJson('/api/login/test')->assertOk()->json('token');

    $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('email', 'test@example.com');
});

test('test login without seed user gives 404', function () {
    $this->postJson('/api/login/test')->assertNotFound();
});

test('email code and password login are gone', function () {
    $this->postJson('/api/login/code', ['email' => 'a@b.be'])->assertNotFound();
    $this->postJson('/api/login/verify', ['email' => 'a@b.be', 'code' => '123456'])->assertNotFound();
    $this->postJson('/api/register', [])->assertNotFound();
    $this->postJson('/api/login', [])->assertNotFound();
});
