<?php

namespace App\Http\Controllers;

use App\Models\Friendship;
use App\Models\User;
use App\Services\ExpoPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FriendController extends Controller
{
    public function indexUsers(Request $request): JsonResponse
    {
        $me = $request->user();
        $search = trim((string) $request->query('search', ''));

        // De code mag met of zonder "UITX", streepje en hoofdletters: "4k9p" vindt "UITX-4K9P".
        $code = 'UITX-'.str($search)->upper()->remove(['-', ' '])->chopStart('UITX');

        $users = User::query()
            ->whereKeyNot($me->getKey())
            // Te korte zoekterm: lege lijst.
            ->when(mb_strlen($search) < 2, fn ($query) => $query->whereRaw('0 = 1'))
            ->where(fn ($query) => $query->whereLike('name', "%{$search}%")->orWhere('friend_code', $code))
            ->orderBy('name')
            ->paginate(20)
            ->through(fn ($user) => $this->userCard($me, $user));

        return response()->json($users);
    }

    public function showUser(Request $request, User $user): JsonResponse
    {
        return response()->json($this->userCard($request->user(), $user));
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->getKey();

        $friendships = Friendship::query()
            ->where(function ($query) use ($userId) {
                $query->where('requester_id', $userId)
                    ->orWhere('addressee_id', $userId);
            })
            ->with(['requester:id,name,avatar_url', 'addressee:id,name,avatar_url'])
            ->get();

        return response()->json($friendships);
    }

    public function request(Request $request, User $user, ExpoPushService $push): JsonResponse
    {
        $requesterId = $request->user()->getKey();

        if ($requesterId === $user->getKey()) {
            return response()->json(['message' => 'Je kunt jezelf geen vriend verzoek sturen.'], 422);
        }

        $existing = Friendship::query()
            ->where(function ($query) use ($requesterId, $user) {
                $query->where(function ($query) use ($requesterId, $user) {
                    $query->where('requester_id', $requesterId)
                        ->where('addressee_id', $user->getKey());
                })->orWhere(function ($query) use ($requesterId, $user) {
                    $query->where('requester_id', $user->getKey())
                        ->where('addressee_id', $requesterId);
                });
            })
            ->first();

        if ($existing) {
            return response()->json(['message' => 'Er bestaat al een vriendschapsverzoek of vriendschap.'], 409);
        }

        $friendship = Friendship::create([
            'requester_id' => $requesterId,
            'addressee_id' => $user->getKey(),
            'status' => 'pending',
        ]);

        $push->send(
            token: $user->expo_push_token,
            title: 'Nieuw vriendschapsverzoek',
            body: "{$request->user()->name} wil vrienden met je worden op UiTX.",
            data: [
                'type' => 'friend_request',
                'user_id' => $requesterId,
            ]
        );

        return response()->json($friendship, 201);
    }

    public function accept(Request $request, User $user, ExpoPushService $push): JsonResponse
    {
        $friendship = Friendship::query()
            ->where('requester_id', $user->getKey())
            ->where('addressee_id', $requesterId = $request->user()->getKey())
            ->where('status', 'pending')
            ->first();

        if (! $friendship) {
            return response()->json(['message' => 'Vriendschapsverzoek niet gevonden.'], 404);
        }

        $friendship->update(['status' => 'accepted']);

        $push->send(
            token: $user->expo_push_token,
            title: 'Vriendschapsverzoek geaccepteerd',
            body: "{$request->user()->name} heeft je vriendschapsverzoek geaccepteerd!",
            data: [
                'type' => 'friend_accepted',
                'user_id' => $request->user()->getKey(),
            ]
        );

        return response()->json($friendship);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $userId = $request->user()->getKey();

        $deleted = Friendship::query()
            ->where(function ($query) use ($userId, $user) {
                $query->where(function ($query) use ($userId, $user) {
                    $query->where('requester_id', $userId)
                        ->where('addressee_id', $user->getKey());
                })->orWhere(function ($query) use ($userId, $user) {
                    $query->where('requester_id', $user->getKey())
                        ->where('addressee_id', $userId);
                });
            })
            ->delete();

        if (! $deleted) {
            return response()->json(['message' => 'Vriendschap niet gevonden.'], 404);
        }

        return response()->json(['message' => 'Vriendschap verwijderd.']);
    }

    // Geen e-mail en geen vriendencode van anderen.
    private function userCard(User $me, User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
            'relation' => $me->relationTo($user),
        ];
    }
}
