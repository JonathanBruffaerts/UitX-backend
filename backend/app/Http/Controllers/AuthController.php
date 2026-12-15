<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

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

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ], [
            'email.email' => 'Dit e-mailadres klopt niet.',
            'email.unique' => 'Er bestaat al een account met dit e-mailadres.',
        ]);

        // de 'hashed' cast in User hasht het wachtwoord zelf
        $user = User::create($validated);

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('mobile-app')->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        // zelfde melding bij onbekende mail en fout wachtwoord, anders kan iedereen mails aftoetsen
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Verkeerde e-mail of wachtwoord.'], 401);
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
            'expo_push_token' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $user->update($validated);

        return response()->json($user);
    }

    // vrienden en events gaan mee via cascade in de database, tokens nie (die hangen aan een morph)
    public function destroyMe(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->deleteAvatarFile($user);
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'Je account is verwijderd.',
        ]);
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $this->deleteAvatarFile($user);
        // enkel het pad opslaan, de link maakt User zelf (zie avatarUrl)
        $user->update(['avatar_url' => $request->file('avatar')->store('avatars', 'public')]);

        return response()->json($user);
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->deleteAvatarFile($user);
        $user->update(['avatar_url' => null]);

        return response()->json($user);
    }

    // getRawOriginal: het pad zelf, nie de link van de accessor. Een link (seeder) is geen bestand bij ons
    private function deleteAvatarFile(User $user): void
    {
        $path = $user->getRawOriginal('avatar_url');

        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }
}
