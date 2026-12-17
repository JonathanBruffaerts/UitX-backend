<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.cron.secret' => 'geheim']);
    Http::fake(['exp.host/*' => Http::response(['data' => ['status' => 'ok']])]);
    // nie op een kwartier: dan start schedule:run de pushes in een apart proces, buiten de test
    $this->travelTo(Carbon::parse('2026-12-11 12:07'));
});

test('the cron routes need the right secret', function (string $url) {
    $this->postJson($url, ['email' => 'jan@test.be'])->assertUnauthorized();
    $this->postJson($url, ['email' => 'jan@test.be'], ['X-Cron-Secret' => 'fout'])->assertUnauthorized();
})->with(['/api/cron/run', '/api/cron/test-push']);

test('the cron routes are off without a secret on the server', function (string $url) {
    config(['services.cron.secret' => null]);

    $this->postJson($url, ['email' => 'jan@test.be'], ['X-Cron-Secret' => ''])->assertForbidden();
})->with(['/api/cron/run', '/api/cron/test-push']);

test('cron run runs the schedule with the right secret', function () {
    $this->postJson('/api/cron/run', [], ['X-Cron-Secret' => 'geheim'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('output', fn ($output) => str_contains($output, 'No scheduled commands are ready to run'));
});

test('cron test-push sends the push after the event', function () {
    $user = User::factory()->create(['email' => 'jan@test.be', 'expo_push_token' => 'ExponentPushToken[abcdefghijklmnop]']);
    eventFromTo('morgen', now()->addDay(), now()->addDay()->addHours(2));
    $user->userEvents()->create(['event_id' => 'morgen', 'is_going' => true]);

    $this->postJson('/api/cron/test-push', ['email' => 'jan@test.be'], ['X-Cron-Secret' => 'geheim'])
        ->assertOk()
        ->assertJsonPath('ok', true);

    Http::assertSent(fn ($request) => $request['title'] === 'Was je er?' && $request['categoryId'] === 'na_event');
});

test('cron test-push gives 422 for an unknown email', function () {
    $this->postJson('/api/cron/test-push', ['email' => 'niemand@test.be'], ['X-Cron-Secret' => 'geheim'])
        ->assertUnprocessable()
        ->assertJsonPath('ok', false);

    Http::assertNothingSent();
});
