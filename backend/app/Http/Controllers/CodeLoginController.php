<?php

namespace App\Http\Controllers;

use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// Login zonder wachtwoord. UiTID vervangt later alleen deze controller en de routes.
class CodeLoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function sendCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        LoginCode::updateOrCreate(
            ['email' => $validated['email']],
            ['code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(10), 'attempts' => 0],
        );

        Mail::to($validated['email'])->send(new LoginCodeMail($code));

        return response()->json(['message' => 'code_sent']);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $loginCode = LoginCode::where('email', $validated['email'])->first();

        if (! $loginCode || $loginCode->expires_at->isPast()) {
            return response()->json(['error' => 'code_expired'], 422);
        }

        if ($loginCode->attempts >= self::MAX_ATTEMPTS) {
            return response()->json(['error' => 'too_many_attempts'], 429);
        }

        if (! Hash::check($validated['code'], $loginCode->code_hash)) {
            $loginCode->increment('attempts');

            return response()->json(['error' => 'invalid_code'], 422);
        }

        $loginCode->delete();

        // Nieuw account: de naam is verplicht, dus tijdelijk het stuk voor de @. De app vraagt de echte naam via PATCH /me.
        $user = User::firstOrCreate(
            ['email' => $validated['email']],
            ['name' => Str::before($validated['email'], '@')],
        );

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('mobile-app')->plainTextToken,
            'is_new' => $user->wasRecentlyCreated,
        ]);
    }
}
