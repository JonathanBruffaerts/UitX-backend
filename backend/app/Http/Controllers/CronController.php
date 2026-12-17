<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

// Voor cron-job.org: render free slaapt na 15 min, dus de planner (schedule:work) draait daar nie.
// Geen token, wel de header X-Cron-Secret = CRON_SECRET.
class CronController extends Controller
{
    // De planning van routes/console.php: pushes elke 15 min, refresh-dates om 3u.
    public function run(Request $request): JsonResponse
    {
        $this->checkSecret($request);

        $code = Artisan::call('schedule:run');

        return response()->json(['ok' => $code === 0, 'output' => trim(Artisan::output())]);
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
