<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('register makes a user and gives a token', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'Lotte',
        'email' => 'lotte@test.be',
        'password' => 'geheim123',
    ])->assertCreated();

    $response->assertJsonPath('user.name', 'Lotte')->assertJsonMissingPath('user.email')->assertJsonMissingPath('user.password');

    $this->withToken($response->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('name', 'Lotte');
    expect(User::first()->password)->not->toBe('geheim123');
});

test('register needs a free email and a password of 8 characters', function () {
    User::factory()->create(['email' => 'lotte@test.be']);

    $this->postJson('/api/register', ['name' => 'Lotte', 'email' => 'lotte@test.be', 'password' => 'kort'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

test('register says in dutch what is wrong with the email', function () {
    User::factory()->create(['email' => 'lotte@test.be']);

    $this->postJson('/api/register', ['name' => 'Lotte', 'email' => 'lotte@test.be', 'password' => 'geheim123'])
        ->assertJsonValidationErrors(['email' => 'Er bestaat al een account met dit e-mailadres.']);
    $this->postJson('/api/register', ['name' => 'Lotte', 'email' => 'test@', 'password' => 'geheim123'])
        ->assertJsonValidationErrors(['email' => 'Dit e-mailadres klopt niet.']);
});

test('login with the right password gives a token', function () {
    User::factory()->create(['email' => 'lotte@test.be', 'password' => 'geheim123']);

    $token = $this->postJson('/api/login', ['email' => 'lotte@test.be', 'password' => 'geheim123'])->assertOk()->json('token');

    $this->withToken($token)->getJson('/api/me')->assertOk();
});

test('login with a wrong password or unknown email gives 401', function () {
    User::factory()->create(['email' => 'lotte@test.be', 'password' => 'geheim123']);

    $this->postJson('/api/login', ['email' => 'lotte@test.be', 'password' => 'fout1234'])->assertUnauthorized();
    $this->postJson('/api/login', ['email' => 'niemand@test.be', 'password' => 'geheim123'])->assertUnauthorized();
});

test('a user without password cannot log in', function () {
    User::factory()->create(['email' => 'lotte@test.be']);

    $this->postJson('/api/login', ['email' => 'lotte@test.be', 'password' => 'geheim123'])->assertUnauthorized();
});

test('login is blocked after 5 tries per minute for that email only', function () {
    foreach (range(1, 5) as $try) {
        $this->postJson('/api/login', ['email' => 'lotte@test.be', 'password' => 'fout1234'])->assertUnauthorized();
    }

    $this->postJson('/api/login', ['email' => 'lotte@test.be', 'password' => 'fout1234'])->assertTooManyRequests();
    $this->postJson('/api/login', ['email' => 'jonas@test.be', 'password' => 'fout1234'])->assertUnauthorized();
});

test('a token stops working after 30 days', function () {
    User::factory()->create(['email' => 'lotte@test.be', 'password' => 'geheim123']);
    $token = $this->postJson('/api/login', ['email' => 'lotte@test.be', 'password' => 'geheim123'])->json('token');

    $this->travel(29)->days();
    $this->withToken($token)->getJson('/api/me')->assertOk();

    $this->app['auth']->forgetGuards();
    $this->travel(2)->days();
    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
});
