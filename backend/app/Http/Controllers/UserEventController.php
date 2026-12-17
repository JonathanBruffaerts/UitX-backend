<?php

namespace App\Http\Controllers;

use App\Models\EventCache;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $events = $request->user()->userEvents()
            // closure laten staan: zonder haakjes wordt het "user_id = ik AND going OR saved"
            // en dan krijgt ge de bewaarde events van alle users
            ->where(function ($query) {
                $query->where('is_going', true)
                    ->orWhere('is_saved', true);
            })
            ->with('event')
            ->orderByDesc('updated_at')
            ->get();

        return response()->json($events);
    }

    public function setGoing(Request $request, string $eventId): JsonResponse
    {
        $entry = $this->updateState($request, $eventId, 'is_going', true);

        return response()->json($entry, 201);
    }

    public function unsetGoing(Request $request, string $eventId): JsonResponse
    {
        $entry = $this->updateState($request, $eventId, 'is_going', false);

        return response()->json($entry);
    }

    public function save(Request $request, string $eventId): JsonResponse
    {
        $entry = $this->updateState($request, $eventId, 'is_saved', true);

        return response()->json($entry, 201);
    }

    public function unsave(Request $request, string $eventId): JsonResponse
    {
        $entry = $this->updateState($request, $eventId, 'is_saved', false);

        return response()->json($entry);
    }

    public function checkIn(Request $request, string $eventId): JsonResponse
    {
        $entry = $request->user()->userEvents()->firstOrNew(['event_id' => $eventId]);

        // Wie incheckt, gaat ook naar het event (is_going). Zo zien je vrienden het.
        $entry->is_going = true;
        $entry->checked_in = true;
        $entry->save();

        return response()->json($entry->load('event'));
    }

    public function rate(Request $request, string $eventId): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $entry = $request->user()->userEvents()->firstOrNew(['event_id' => $eventId]);

        // geen rating zonder check-in: checked_in = "ik was er"
        if (! $entry->checked_in) {
            return response()->json(['message' => 'Je kan pas een score geven als je er was.'], 422);
        }

        $entry->rating = $validated['rating'];
        $entry->save();

        return response()->json($entry->load('event'));
    }

    public function friendsEvents(Request $request): JsonResponse
    {
        $user = $request->user();

        $events = UserEvent::query()
            ->whereIn('user_id', $user->friendIds())
            ->where('is_going', true)
            ->with(['user:id,name,avatar_url', 'event'])
            ->get()
            ->filter(fn ($entry) => $this->isUpcoming($entry))
            // ->values() laten staan, na filter() zijn er gaten in de nummers en dan wordt het een object en crasht de app
            ->values();

        EventCache::addExtras($events->pluck('event'), $user);

        return response()->json($events);
    }

    public function eventsOfFriend(Request $request, User $user): JsonResponse
    {
        if (! $request->user()->friendIds()->contains($user->id)) {
            return response()->json(['message' => 'Dit is geen vriend van jou.'], 403);
        }

        $events = $user->userEvents()
            ->where('is_going', true)
            ->with('event')
            ->get()
            ->filter(fn ($entry) => $this->isUpcoming($entry))
            // ->values() laten staan, zie friendsEvents()
            ->values();

        EventCache::addExtras($events->pluck('event'), $request->user());

        return response()->json($events);
    }

    // Alleen komende events, net als GET /events (zonder event in de cache: weg).
    private function isUpcoming(UserEvent $entry): bool
    {
        return $entry->event !== null && ! $entry->event->isOver();
    }

    private function updateState(Request $request, string $eventId, string $column, bool $value): UserEvent
    {
        $entry = $request->user()->userEvents()->firstOrNew(['event_id' => $eventId]);

        // $column is "is_going" of "is_saved"
        $entry->{$column} = $value;

        // de rij nooit wissen, ook niet als going en saved allebei uit staan:
        // anders zijn check-in, rating en de *_notified_at weg en komt dezelfde push opnieuw
        $entry->save();

        return $entry->load('event');
    }
}
