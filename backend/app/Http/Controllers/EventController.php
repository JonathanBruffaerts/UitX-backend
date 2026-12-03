<?php

namespace App\Http\Controllers;

use App\Models\EventCache;
use App\Services\UitdatabankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function __construct(private UitdatabankService $uitdatabank) {}

    public function index(Request $request): JsonResponse
    {
        // Met een key halen we elk uur nieuwe events op. Zonder key blijft alleen de cache.
        $isStale = ! EventCache::where('cached_at', '>', now()->subHour())->exists();

        if ($this->uitdatabank->hasKey() && $isStale && ! $this->uitdatabank->refresh() && ! EventCache::exists()) {
            return response()->json(['message' => 'UiTdatabank is momenteel niet beschikbaar.'], 502);
        }

        $events = EventCache::query()
            ->when($request->filled('city'), fn ($query) => $query->where('city', $request->string('city')->toString()))
            ->when($request->filled('search'), fn ($query) => $query->where('title', 'like', '%'.$request->string('search')->toString().'%'))
            ->orderBy('start_date')
            ->paginate(20);

        return response()->json($events);
    }

    public function show(string $eventId): JsonResponse
    {
        $event = EventCache::find($eventId);

        if (! $event && $this->uitdatabank->hasKey()) {
            $event = $this->uitdatabank->find($eventId);
        }

        if (! $event) {
            return response()->json(['message' => 'Event niet gevonden.'], 404);
        }

        return response()->json($event->payload);
    }
}
