<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    // Alleen lokaal: log in als de seed-gebruiker met friend code UITX-TEST.
    public function testLogin(): JsonResponse
    {
        $user = User::where('friend_code', 'UITX-TEST')->first();

        if (! $user) {
            return response()->json(['message' => 'Geen testgebruiker. Doe eerst php artisan db:seed.'], 404);
        }

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('mobile-app')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        // Geen pushmeldingen meer naar deze gsm na uitloggen.
        $request->user()->update(['expo_push_token' => null]);

        return response()->json([
            'message' => 'Succesvol uitgelogd.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user());
    }

    public function updateMe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'avatar_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'language' => ['sometimes', 'string', 'in:nl,fr,en'],
            'expo_push_token' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $user->update($validated);

        return response()->json($user);
    }
}