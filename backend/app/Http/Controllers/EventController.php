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
            // search() heeft de events al in events_cache gestoken, hier halen we ze terug op
            // whereIn geeft ze nie in de volgorde van publiq, dus sortBy zet ze terug
            // values(): opnieuw nummeren vanaf 0, anders wordt de lijst in JSON een object
            $events = EventCache::whereIn('event_id', $found['ids'])->get()
                ->sortBy(fn ($event) => array_search($event->event_id, $found['ids']))
                ->values();
            // Publiq geeft maximaal 10.000 resultaten (start mag niet hoger).
            $total = min($found['total'], 10000);
        } else {
            // geen client id of publiq faalt: zoeken in onze tabel events_cache
            $all = $this->searchInCache($request);
            $events = $all->forPage($page, self::PER_PAGE)->values();
            $total = $all->count();
        }

        // publieke route, dus $request->user() is hier altijd null (standaard guard = web)
        // auth('sanctum') leest de token zelf: met token kennen we de user (my_status, friends_going), zonder => null
        EventCache::addExtras($events, auth('sanctum')->user());

        return response()->json(new LengthAwarePaginator(
            $events,
            $total,
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        ));
    }

    // Het lijstje van de jongerenjury.
    public function jury(): JsonResponse
    {
        $ids = DB::table('jury_events')->pluck('event_id');

        $events = EventCache::whereIn('event_id', $ids)->orderBy('start_date')->get()
            ->reject(fn ($event) => $event->isOver())
            ->values();

        // auth('sanctum') ipv $request->user(): zie index()
        EventCache::addExtras($events, auth('sanctum')->user());

        return response()->json($events);
    }

    // Uit events_cache. Staat het event er niet in, dan halen we het bij publiq en bewaren het in events_cache.
    // Zelfde vorm als een event in de lijsten (met payload), zodat de app overal toEvent() kan gebruiken.
    public function show(string $eventId): JsonResponse
    {
        $event = EventCache::find($eventId);

        if (! $event && $this->uitdatabank->hasClientId()) {
            $event = $this->uitdatabank->find($eventId);
        }

        if (! $event) {
            return response()->json(['message' => 'Event niet gevonden.'], 404);
        }

        return response()->json($event->withExtras(auth('sanctum')->user()));
    }

    // Live zoeken bij publiq. "cache" is hier 2 dingen, nie verwarren:
    // - de zoekcache van Laravel (Cache::remember, tabel cache): per vraag de id's, 10 minuten, zo gaat dezelfde vraag nie opnieuw naar publiq
    // - de tabel events_cache: de events zelf, die vult search()
    // Null zonder client id of als publiq faalt: dan zoeken we in events_cache.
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
        // stukken van de q-parameter van publiq, op het einde aan elkaar met AND
        $qParts = [];

        if ($request->filled('search')) {
            $filters['text'] = $request->string('search')->toString();
        }

        if ($request->filled('category')) {
            $termIds = collect(explode(',', $request->string('category')->toString()))
                ->flatMap(fn ($category) => EventCache::CATEGORY_TERMS[$category] ?? []);

            if ($termIds->isNotEmpty()) {
                // bv. terms.id:(0.50.4.0.0 OR 0.49.0.0.0)
                $qParts[] = 'terms.id:('.$termIds->implode(' OR ').')';
            }
        }

        // Een postcode gaat als postalCode, een naam als addressLocality (in elke taal).
        if ($request->filled('city')) {
            $city = trim($request->string('city')->toString());

            if (ctype_digit($city)) {
                $filters['postalCode'] = $city;
            } else {
                // bv. address.\*.addressLocality:"Gent" (* = elke taal), aanhalingstekens eruit anders breekt de q
                $qParts[] = 'address.\*.addressLocality:"'.str_replace('"', '', $city).'"';
            }
        }

        // Zonder plaats zoeken we rond Brussel, behalve met region=all of een zoekterm (heel Belgie).
        // zoekterm erbij: anders gaf search=Gent alleen events rond Brussel
        if ($request->filled('coordinates')) {
            $filters['coordinates'] = $request->string('coordinates')->toString();
            $filters['distance'] = rtrim($request->string('distance')->toString(), 'km').'km';
        } elseif (! $request->filled('city') && ! $request->filled('search') && $request->query('region') !== 'all') {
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

        if ($qParts) {
            $filters['q'] = implode(' AND ', $qParts);
        }

        return $filters;
    }

    // Terugval zonder publiq, op de tabel events_cache. Nie helemaal dezelfde filters als bij publiq:
    // geen standaardregio Brussel, geen minAge, search zoekt alleen in titel en stad, volgorde op start_date.
    // city en title zijn kolommen => in SQL. categorie, datum, prijs en afstand zitten in de payload => na get() in PHP
    private function searchInCache(Request $request): Collection
    {
        $query = EventCache::query();

        // whereLike en nie where 'like': op postgres maakt like wel verschil tussen hoofdletters ("gent" vindt "Gent" dan nie)
        if ($request->filled('city')) {
            $query->whereLike('city', $request->query('city'));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->query('search').'%';
            // tussen haakjes: city AND (title OR city), zonder haakjes negeert de OR de stadfilter
            $query->where(fn ($inner) => $inner->whereLike('title', $search)->orWhereLike('city', $search));
        }

        $events = $query->orderBy('start_date')->get()->reject(fn ($event) => $event->isOver());

        if ($request->filled('category')) {
            $categories = explode(',', $request->query('category'));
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
            $maxPrice = (float) $request->query('price_max');

            // zonder prijs valt een event weg bij een prijsfilter
            $events = $events->filter(function ($event) use ($maxPrice) {
                $price = $event->minPrice();

                return $price !== null && $price <= $maxPrice;
            });
        }

        if ($request->filled('coordinates')) {
            $point = explode(',', $request->query('coordinates'));
            $latitude = (float) $point[0];
            $longitude = (float) $point[1];
            // de regex in index() laat alleen "10" of "10km" toe
            $maxDistance = (float) str_replace('km', '', $request->query('distance'));

            $events = $events->filter(function ($event) use ($latitude, $longitude, $maxDistance) {
                if ($event->latitude === null) {
                    return false;
                }

                return $this->distanceInKm($latitude, $longitude, (float) $event->latitude, (float) $event->longitude) <= $maxDistance;
            });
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
