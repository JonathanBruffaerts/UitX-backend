<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

// post() en nie postJson(): een bestand kan nie in json
function upload($test, User $user, UploadedFile $file)
{
    return $test->actingAs($user)->post('/api/me/avatar', ['avatar' => $file], ['Accept' => 'application/json']);
}

test('upload a photo stores the file and gives a full link', function () {
    $user = User::factory()->create();

    $response = upload($this, $user, UploadedFile::fake()->image('foto.jpg'))->assertOk();

    $path = $user->fresh()->getRawOriginal('avatar_url');
    Storage::disk('public')->assertExists($path);
    expect($response->json('avatar_url'))->toBe(url('storage/'.$path));
});

test('a new photo removes the old file', function () {
    $user = User::factory()->create();
    upload($this, $user, UploadedFile::fake()->image('oud.jpg'));
    $oldPath = $user->fresh()->getRawOriginal('avatar_url');

    upload($this, $user, UploadedFile::fake()->image('nieuw.png'))->assertOk();

    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($user->fresh()->getRawOriginal('avatar_url'));
});

test('delete removes the photo', function () {
    $user = User::factory()->create();
    upload($this, $user, UploadedFile::fake()->image('foto.jpg'));
    $path = $user->fresh()->getRawOriginal('avatar_url');

    $this->actingAs($user)->deleteJson('/api/me/avatar')->assertOk()->assertJsonPath('avatar_url', null);

    Storage::disk('public')->assertMissing($path);
});

test('a normal link stays a link', function () {
    $user = User::factory()->create(['avatar_url' => 'https://i.pravatar.cc/150?img=1']);

    $this->actingAs($user)->getJson('/api/me')->assertJsonPath('avatar_url', 'https://i.pravatar.cc/150?img=1');
    $this->actingAs($user)->deleteJson('/api/me/avatar')->assertOk()->assertJsonPath('avatar_url', null);
});

test('only images up to 5 MB', function () {
    $user = User::factory()->create();

    upload($this, $user, UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'))->assertUnprocessable();
    upload($this, $user, UploadedFile::fake()->image('groot.jpg')->size(6000))->assertUnprocessable();
    $this->actingAs($user)->postJson('/api/me/avatar')->assertUnprocessable();
    expect($user->fresh()->avatar_url)->toBeNull();
});

test('upload needs a login', function () {
    $this->post('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json'])
        ->assertUnauthorized();
});

test('PATCH /me cannot change the photo', function () {
    $other = User::factory()->create();
    upload($this, $other, UploadedFile::fake()->image('foto.jpg'));
    $otherPath = $other->fresh()->getRawOriginal('avatar_url');
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson('/api/me', ['avatar_url' => 'ftp://x/../../'.$otherPath])->assertOk();
    $this->actingAs($user)->deleteJson('/api/me/avatar')->assertOk();

    expect($user->fresh()->avatar_url)->toBeNull();
    Storage::disk('public')->assertExists($otherPath);
});
