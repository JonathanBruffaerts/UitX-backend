<?php

namespace App\Http\Controllers;

use App\Models\EventCache;
use App\Services\UitdatabankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EventController extends Controller
{
    public function __construct(private UitdatabankService $uitdatabank) {}

    public function index(Request $request): JsonResponse
    {
        // Zoals publiq: coordinates="lat,lng" en distance="10km" (of "10"). distance altijd samen met coordinates.
        $request->validate([
            'coordinates' => ['nullable', 'required_with:distance', 'regex:/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/'],
            'distance' => ['nullable', 'regex:/^\d+(\.\d+)?(km)?$/'],
        ]);

        // Met een client id halen we elk uur nieuwe events op. Zonder client id blijft alleen de cache.
        // Mislukt het ophalen, dan pas na 10 minuten opnieuw proberen (limiet publiq: 60.000 requests per dag).
        $isStale = ! EventCache::where('cached_at', '>', now()->subHour())->exists();
        $mayTry = $isStale && $this->uitdatabank->hasClientId() && Cache::add('uitdatabank_refresh', true, now()->addMinutes(10));

        if ($mayTry && ! $this->uitdatabank->refresh() && ! EventCache::exists()) {
            return response()->json(['message' => 'UiTdatabank is momenteel niet beschikbaar.'], 502);
        }

        $user = auth('sanctum')->user();

        $events = EventCache::query()
            // like: hoofdletters maken niet uit ("gent" vindt "Gent").
            ->when($request->filled('city'), fn ($query) => $query->where('city', 'like', $request->string('city')->toString()))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%'.$request->string('search')->toString().'%';
                $query->where(fn ($query) => $query->where('title', 'like', $search)->orWhere('city', 'like', $search));
            })
            ->orderBy('start_date')
            ->get()
            ->reject(fn ($event) => $event->isOver());

        if ($request->filled('category')) {
            $categories = explode(',', $request->string('category')->toString());
            $events = $events->filter(fn ($event) => in_array($event->category(), $categories));
        }

        if ($request->filled('when') && $request->string('when')->toString() !== 'all') {
            $events = $events->filter(fn ($event) => $this->isInPeriod($event, $request->string('when')->toString()));
        }

        if ($request->boolean('free')) {
            $events = $events->filter(fn ($event) => $event->minPrice() === 0.0);
        }

        if ($request->filled('price_max')) {
            $events = $events->filter(fn ($event) => $event->minPrice() !== null && $event->minPrice() <= (float) $request->query('price_max'));
        }

        if ($request->filled('coordinates') && $request->filled('distance')) {
            [$latitude, $longitude] = array_map('floatval', explode(',', $request->string('coordinates')->toString()));
            $distance = (float) rtrim($request->string('distance')->toString(), 'km');

            $events = $events->filter(fn ($event) => $event->latitude !== null
                && $this->distanceInKm($latitude, $longitude, (float) $event->latitude, (float) $event->longitude) <= $distance);
        }

        $page = max(1, (int) $request->query('page', 1));
        $events = new LengthAwarePaginator(
            $events->forPage($page, 20)->map(fn ($event) => $event->withExtras($user))->values(),
            $events->count(),
            20,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return response()->json($events);
    }

    // Het lijstje van de jongerenjury.
    public function jury(): JsonResponse
    {
        $user = auth('sanctum')->user();
        $ids = DB::table('jury_events')->pluck('event_id');

        $events = EventCache::whereIn('event_id', $ids)->orderBy('start_date')->get()
            ->reject(fn ($event) => $event->isOver())
            ->values()
            ->map(fn ($event) => $event->withExtras($user));

        return response()->json($events);
    }

    private function isInPeriod(EventCache $event, string $when): bool
    {
        $start = $event->start_date;

        return match ($when) {
            'today' => $start->isToday(),
            'tomorrow' => $start->isTomorrow(),
            'weekend' => $start->isWeekend() && $start->between(now()->startOfDay(), now()->addDays(7)),
            'month' => $start->isSameMonth(now()),
            default => true,
        };
    }

    // Haversine: afstand in km tussen twee punten.
    private function distanceInKm(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $latitudeDelta = deg2rad($toLatitude - $fromLatitude);
        $longitudeDelta = deg2rad($toLongitude - $fromLongitude);
        $a = sin($latitudeDelta / 2) ** 2 + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin($longitudeDelta / 2) ** 2;

        return 6371 * 2 * asin(sqrt($a));
    }

    // Alleen uit de cache. Alle events komen uit de lijst van de Search API.
    public function show(string $eventId): JsonResponse
    {
        $event = EventCache::find($eventId);

        if (! $event) {
            return response()->json(['message' => 'Event niet gevonden.'], 404);
        }

        return response()->json(array_merge($event->payload, $event->withExtras(auth('sanctum')->user())->only(['event_id', 'category', 'friends_going', 'my_status'])));
    }
}
