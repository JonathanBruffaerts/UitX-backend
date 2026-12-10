<?php

namespace App\Http\Controllers;

use App\Models\EventCache;
use App\Services\UitdatabankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EventController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private UitdatabankService $uitdatabank) {}

    public function index(Request $request): JsonResponse
    {
        // Zoals publiq: coordinates="lat,lng" en distance="10km" (of "10"), altijd samen.
        $request->validate([
            'coordinates' => ['nullable', 'required_with:distance', 'regex:/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/'],
            'distance' => ['nullable', 'required_with:coordinates', 'regex:/^\d+(\.\d+)?(km)?$/'],
            'date_from' => ['nullable', 'required_if:when,date', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'price_max' => ['nullable', 'numeric', 'min:0'],
            // altijd tekst: ?when[]=x is een array en dat gaf een 500
            'search' => ['nullable', 'string'],
            'category' => ['nullable', 'string'],
            'city' => ['nullable', 'string'],
            'when' => ['nullable', 'string'],
            'region' => ['nullable', 'string'],
        ]);

        $page = max(1, (int) $request->query('page', 1));
        $found = $this->searchAtPubliq($request, $page);

        if ($found) {
            $events = EventCache::whereIn('event_id', $found['ids'])->get()
                ->sortBy(fn ($event) => array_search($event->event_id, $found['ids']))
                ->values();
            // Publiq geeft maximaal 10.000 resultaten (start mag niet hoger).
            $total = min($found['total'], 10000);
        } else {
            $all = $this->searchInCache($request);
            $events = $all->forPage($page, self::PER_PAGE)->values();
            $total = $all->count();
        }

        $user = auth('sanctum')->user();

        return response()->json(new LengthAwarePaginator(
            $events->map(fn ($event) => $event->withExtras($user)),
            $total,
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        ));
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

    // Uit de cache. Staat het event er niet in, dan halen we het bij publiq.
    // Zelfde vorm als een event in de lijsten (met payload), zodat de app overal toEvent() kan gebruiken.
    public function show(string $eventId): JsonResponse
    {
        $event = EventCache::find($eventId)
            ?? ($this->uitdatabank->hasClientId() ? $this->uitdatabank->find($eventId) : null);

        if (! $event) {
            return response()->json(['message' => 'Event niet gevonden.'], 404);
        }

        return response()->json($event->withExtras(auth('sanctum')->user()));
    }

    // Live zoeken bij publiq. De id's blijven 10 minuten bewaard per vraag, zodat dezelfde vraag niet opnieuw naar publiq gaat.
    // Null zonder client id of als publiq faalt: dan zoeken we in de cache.
    private function searchAtPubliq(Request $request, int $page): ?array
    {
        if (! $this->uitdatabank->hasClientId()) {
            return null;
        }

        return Cache::remember(
            'events:'.md5((string) $request->getQueryString()),
            now()->addMinutes(10),
            fn () => $this->uitdatabank->search($this->publiqFilters($request), ($page - 1) * self::PER_PAGE),
        );
    }

    // De filters van de app als parameters van de Search API.
    private function publiqFilters(Request $request): array
    {
        $filters = [];
        $query = [];

        if ($request->filled('search')) {
            $filters['text'] = $request->string('search')->toString();
        }

        if ($request->filled('category')) {
            $termIds = collect(explode(',', $request->string('category')->toString()))
                ->flatMap(fn ($category) => EventCache::CATEGORY_TERMS[$category] ?? []);

            if ($termIds->isNotEmpty()) {
                $query[] = 'terms.id:('.$termIds->implode(' OR ').')';
            }
        }

        // Een postcode gaat als postalCode, een naam als addressLocality (in elke taal).
        if ($request->filled('city')) {
            $city = trim($request->string('city')->toString());

            if (ctype_digit($city)) {
                $filters['postalCode'] = $city;
            } else {
                $query[] = 'address.\*.addressLocality:"'.str_replace('"', '', $city).'"';
            }
        }

        // Zonder plaats zoeken we rond Brussel, behalve met region=all (heel Belgie).
        if ($request->filled('coordinates')) {
            $filters['coordinates'] = $request->string('coordinates')->toString();
            $filters['distance'] = rtrim($request->string('distance')->toString(), 'km').'km';
        } elseif (! $request->filled('city') && $request->query('region') !== 'all') {
            $filters += UitdatabankService::BRUSSELS;
        }

        if ($request->boolean('free')) {
            $filters['price'] = 0;
        }

        if ($request->filled('price_max')) {
            $filters['maxPrice'] = (float) $request->query('price_max');
        }

        $period = $this->period($request);

        if ($period) {
            $filters['dateFrom'] = $period[0]->toIso8601String();
            $filters['dateTo'] = $period[1]->toIso8601String();
        }

        if ($query) {
            $filters['q'] = implode(' AND ', $query);
        }

        return $filters;
    }

    // Terugval zonder publiq: dezelfde filters op de events in de cache.
    private function searchInCache(Request $request): Collection
    {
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

        $period = $this->period($request);

        if ($period) {
            $events = $events->filter(fn ($event) => $event->happensBetween(...$period));
        }

        if ($request->boolean('free')) {
            $events = $events->filter(fn ($event) => $event->minPrice() === 0.0);
        }

        if ($request->filled('price_max')) {
            $events = $events->filter(fn ($event) => $event->minPrice() !== null && $event->minPrice() <= (float) $request->query('price_max'));
        }

        if ($request->filled('coordinates')) {
            [$latitude, $longitude] = array_map('floatval', explode(',', $request->string('coordinates')->toString()));
            $distance = (float) rtrim($request->string('distance')->toString(), 'km');

            $events = $events->filter(fn ($event) => $event->latitude !== null
                && $this->distanceInKm($latitude, $longitude, (float) $event->latitude, (float) $event->longitude) <= $distance);
        }

        return $events->values();
    }

    // Begin en einde van de gekozen periode (tijdzone Europe/Brussels), nooit vroeger dan nu. Null = geen datumfilter.
    private function period(Request $request): ?array
    {
        $today = now()->startOfDay();
        $tomorrow = $today->copy()->addDay();
        $saturday = now()->startOfWeek(Carbon::MONDAY)->addDays(5);

        [$from, $to] = match ($request->query('when')) {
            'today' => [$today, $today->copy()->endOfDay()],
            'tomorrow' => [$tomorrow, $tomorrow->copy()->endOfDay()],
            'weekend' => [$saturday, $saturday->copy()->addDay()->endOfDay()],
            'month' => [$today, $today->copy()->endOfMonth()],
            'date' => [
                Carbon::parse($request->query('date_from'))->startOfDay(),
                Carbon::parse($request->query('date_to') ?: $request->query('date_from'))->endOfDay(),
            ],
            default => [null, null],
        };

        return $from ? [$from->max(now()), $to] : null;
    }

    // Haversine: afstand in km tussen twee punten.
    private function distanceInKm(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $latitudeDelta = deg2rad($toLatitude - $fromLatitude);
        $longitudeDelta = deg2rad($toLongitude - $fromLongitude);
        $a = sin($latitudeDelta / 2) ** 2 + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin($longitudeDelta / 2) ** 2;

        return 6371 * 2 * asin(sqrt($a));
    }
}
