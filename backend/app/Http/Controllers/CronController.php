<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

// Voor cron-job.org: render free slaapt na 15 min, dus de planner (schedule:work) draait daar nie.
// Geen token, wel de header X-Cron-Secret = CRON_SECRET.
class CronController extends Controller
{
    // geen schedule:run: render doet ~1 min over het wakker worden en dan is het kwartier al voorbij.
    // beide commando's mogen elke keer draaien, de *_notified_at kolommen houden dubbele pushes tegen
    public function run(Request $request): JsonResponse
    {
        $this->checkSecret($request);

        Artisan::call('events:refresh-dates');
        $output = Artisan::output();
        $code = Artisan::call('events:send-notifications');

        return response()->json(['ok' => $code === 0, 'output' => trim($output.Artisan::output())]);
    }

    // Zelfde als php artisan events:test-push, want op render free is er geen shell.
    public function testPush(Request $request): JsonResponse
    {
        $this->checkSecret($request);

        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $code = Artisan::call('events:test-push', ['email' => $validated['email']]);

        return response()->json(['ok' => $code === 0, 'output' => trim(Artisan::output())], $code === 0 ? 200 : 422);
    }

    private function checkSecret(Request $request): void
    {
        $secret = (string) config('services.cron.secret');

        // leeg op de server = uit, anders komt iedereen binnen met een lege header
        abort_if($secret === '', 403, 'CRON_SECRET staat niet op de server.');
        abort_unless(hash_equals($secret, (string) $request->header('X-Cron-Secret')), 401, 'Fout geheim.');
    }
}
