<?php

use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function storeCode(string $email, string $code = '123456', int $minutes = 10, int $attempts = 0): void
{
    LoginCode::create([
        'email' => $email,
        'code_hash' => Hash::make($code),
        'expires_at' => now()->addMinutes($minutes),
        'attempts' => $attempts,
    ]);
}

test('sending a code stores it hashed and mails it', function () {
    Mail::fake();

    $this->postJson('/api/login/code', ['email' => 'a@example.com'])->assertOk();

    $loginCode = LoginCode::where('email', 'a@example.com')->first();
    expect($loginCode->code_hash)->not->toMatch('/^\d{6}$/');
    expect($loginCode->expires_at->between(now()->addMinutes(9), now()->addMinutes(10)))->toBeTrue();
    Mail::assertSentCount(1);
});

test('sending a code needs a valid email', function () {
    $this->postJson('/api/login/code', ['email' => 'nope'])->assertStatus(422);
});

test('code requests are rate limited', function () {
    Mail::fake();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/login/code', ['email' => 'a@example.com'])->assertOk();
    }
    $this->postJson('/api/login/code', ['email' => 'a@example.com'])->assertStatus(429);
});

test('a correct code logs in an existing user', function () {
    $user = User::factory()->create(['email' => 'a@example.com']);
    storeCode('a@example.com');

    $this->postJson('/api/login/verify', ['email' => 'a@example.com', 'code' => '123456'])
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('is_new', false)
        ->assertJsonStructure(['user', 'token', 'is_new']);

    expect(LoginCode::count())->toBe(0);
});

test('a correct code creates an account for a new email', function () {
    storeCode('new@example.com');

    $this->postJson('/api/login/verify', ['email' => 'new@example.com', 'code' => '123456'])
        ->assertOk()
        ->assertJsonPath('is_new', true)
        ->assertJsonPath('user.name', 'new');

    expect(User::where('email', 'new@example.com')->exists())->toBeTrue();
});

test('the token works and the name can be set with PATCH /me', function () {
    storeCode('new@example.com');
    $token = $this->postJson('/api/login/verify', ['email' => 'new@example.com', 'code' => '123456'])->json('token');

    $this->withToken($token)->patchJson('/api/me', ['name' => 'Sam'])
        ->assertOk()
        ->assertJsonPath('name', 'Sam');
});

test('a wrong code gives invalid_code and counts the attempt', function () {
    storeCode('a@example.com');

    $this->postJson('/api/login/verify', ['email' => 'a@example.com', 'code' => '000000'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'invalid_code');

    expect(LoginCode::first()->attempts)->toBe(1);
});

test('an expired code gives code_expired', function () {
    storeCode('a@example.com', minutes: -1);

    $this->postJson('/api/login/verify', ['email' => 'a@example.com', 'code' => '123456'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'code_expired');
});

test('a missing code gives code_expired', function () {
    $this->postJson('/api/login/verify', ['email' => 'a@example.com', 'code' => '123456'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'code_expired');
});

test('after 5 wrong attempts even the right code is refused', function () {
    storeCode('a@example.com', attempts: 5);

    $this->postJson('/api/login/verify', ['email' => 'a@example.com', 'code' => '123456'])
        ->assertStatus(429)
        ->assertJsonPath('error', 'too_many_attempts');
});

test('a used code cannot be used twice', function () {
    storeCode('a@example.com');
    $data = ['email' => 'a@example.com', 'code' => '123456'];

    $this->postJson('/api/login/verify', $data)->assertOk();
    $this->postJson('/api/login/verify', $data)->assertStatus(422)->assertJsonPath('error', 'code_expired');
});

test('a new code resets the attempts', function () {
    Mail::fake();
    storeCode('a@example.com', attempts: 5);

    $this->postJson('/api/login/code', ['email' => 'a@example.com'])->assertOk();

    expect(LoginCode::where('email', 'a@example.com')->first()->attempts)->toBe(0);
});

test('register and password login still work', function () {
    $this->postJson('/api/register', ['name' => 'Sam', 'email' => 'p@example.com', 'password' => 'secret123'])->assertCreated();
    $this->postJson('/api/login', ['email' => 'p@example.com', 'password' => 'secret123'])->assertOk()->assertJsonStructure(['user', 'token']);
});
