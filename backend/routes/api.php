<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\UserEventController;
use Illuminate\Support\Facades\Route;

// Test-login, alleen lokaal tot UiTID er is (golf 5). Bestaat niet op een server.
if (app()->environment(['local', 'testing'])) {
    Route::post('/login/test', [AuthController::class, 'testLogin'])->name('login.test');
}

// Plan b zolang UiTID er nie is. Max 5 pogingen per minuut per mail (zie AppServiceProvider).
Route::middleware('throttle:login')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
});

// Events (publiek). Met een token geeft de controller ook my_status en friends_going.
Route::get('/events', [EventController::class, 'index'])->name('events.index');
// eerst jury dan {eventId}, anders denkt laravel da "jury" een id is (de eerste route die past wint)
Route::get('/events/jury', [EventController::class, 'jury'])->name('events.jury');
Route::get('/events/{eventId}', [EventController::class, 'show'])->name('events.show');

// Voor cron-job.org, zonder token maar met de header X-Cron-Secret (zie CronController)
Route::post('/cron/run', [CronController::class, 'run'])->name('cron.run');
Route::post('/cron/test-push', [CronController::class, 'testPush'])->name('cron.test-push');

// Beveiligde routes (Sanctum token vereist)
Route::middleware('auth:sanctum')->group(function () {
    // Account
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/me', [AuthController::class, 'me'])->name('me.show');
    Route::patch('/me', [AuthController::class, 'updateMe'])->name('me.update');
    Route::delete('/me', [AuthController::class, 'destroyMe'])->name('me.destroy');
    // POST en nie PATCH: php leest geen bestanden uit een PATCH met multipart
    Route::post('/me/avatar', [AuthController::class, 'updateAvatar'])->name('me.avatar.update');
    Route::delete('/me/avatar', [AuthController::class, 'deleteAvatar'])->name('me.avatar.destroy');

    // Vrienden
    Route::get('/users', [FriendController::class, 'indexUsers'])->name('users.index');
    Route::get('/users/{user}', [FriendController::class, 'showUser'])->name('users.show');
    Route::get('/friends', [FriendController::class, 'index'])->name('friends.index');
    Route::post('/friends/{user}', [FriendController::class, 'sendRequest'])->name('friends.request');
    Route::post('/friends/{user}/accept', [FriendController::class, 'accept'])->name('friends.accept');
    Route::delete('/friends/{user}', [FriendController::class, 'destroy'])->name('friends.destroy');

    // Mijn events & vrienden-events
    Route::get('/me/events', [UserEventController::class, 'index'])->name('me.events');
    Route::post('/events/{eventId}/going', [UserEventController::class, 'setGoing'])->name('events.going.store');
    Route::delete('/events/{eventId}/going', [UserEventController::class, 'unsetGoing'])->name('events.going.destroy');
    Route::post('/events/{eventId}/save', [UserEventController::class, 'save'])->name('events.save.store');
    Route::delete('/events/{eventId}/save', [UserEventController::class, 'unsave'])->name('events.save.destroy');
    Route::post('/events/{eventId}/check-in', [UserEventController::class, 'checkIn'])->name('events.check-in');
    Route::post('/events/{eventId}/rate', [UserEventController::class, 'rate'])->name('events.rate');
    Route::get('/friends/events', [UserEventController::class, 'friendsEvents'])->name('friends.events');
    Route::get('/friends/{user}/events', [UserEventController::class, 'eventsOfFriend'])->name('friends.user-events');
});
