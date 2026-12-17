<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable(['event_id', 'title', 'location_name', 'address', 'city', 'start_date', 'latitude', 'longitude', 'payload', 'cached_at'])]
class EventCache extends Model
{
    protected $table = 'events_cache';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    // Events zonder foto tonen we nergens, ook niet als ze toch in de cache staan (mail van publiq: "of deze weg filteren").
    // geldt voor ELKE query, ook find() en $userEvent->event (dan null). alles zien: withoutGlobalScopes()
    protected static function booted(): void
    {
        static::addGlobalScope('has_image', fn (Builder $query) => $query->whereNotNull('payload->image'));
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'payload' => 'array',
            'cached_at' => 'datetime',
        ];
    }

    // Datums met hun offset, zoals de UiTdatabank ze geeft (bv. 2026-12-05T20:00:00+01:00).
    // nie weghalen: anders stuurt laravel UTC en de app knipt het uur uit de tekst => 1 a 2 uur fout
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:sP');
    }

    // Eventtype-term-id's per categorie van de app, uit de officiele taxonomie: https://taxonomy.uitdatabank.be/terms
    public const CATEGORY_TERMS = [
        'concert' => ['0.50.4.0.0'],
        'expo' => ['0.0.0.0.0'],
        'theater' => ['0.55.0.0.0', '0.54.0.0.0'],
        'film' => ['0.50.6.0.0'],
        'nightlife' => ['0.49.0.0.0'],
        'festival' => ['0.5.0.0.0'],
        'markt' => ['0.37.0.0.0'],
        'workshop' => ['0.3.1.0.0', '0.3.1.0.1'],
        'lezing' => ['0.3.2.0.0'],
        'rondleiding' => ['0.7.0.0.0', '0.17.0.0.0'],
        'feest' => ['0.28.0.0.0', '1.50.0.0.0'],
        'spel' => ['0.50.21.0.0'],
        'sport' => ['0.59.0.0.0'],
    ];

    // Einde uit de UiTdatabank, of het begin als er geen einde is.
    public function endDate(): ?Carbon
    {
        return isset($this->payload['endDate']) ? Carbon::parse($this->payload['endDate']) : $this->start_date;
    }

    // Voorbij als het einde voor nu ligt.
    public function isOver(): bool
    {
        return $this->endDate()?->isPast() ?? false;
    }

    // Loopt het event (een deel van) de tijd tussen from en to? Zonder datums (permanent): altijd.
    public function happensBetween(Carbon $from, Carbon $to): bool
    {
        $end = $this->endDate();

        return ($this->start_date === null || $this->start_date <= $to)
            && ($end === null || $end >= $from);
    }

    // Categorie uit de eventtype-term van de UiTdatabank. Andere types (opendeurdag, beurs, ...) worden "andere".
    public function category(): string
    {
        $termIds = collect($this->payload['terms'] ?? [])->where('domain', 'eventtype')->pluck('id');

        foreach (self::CATEGORY_TERMS as $category => $ids) {
            if ($termIds->intersect($ids)->isNotEmpty()) {
                return $category;
            }
        }

        return 'andere';
    }

    // Laagste prijs uit priceInfo (zonder uitpas, net als de app), of null als er geen prijs is.
    public function minPrice(): ?float
    {
        $prices = collect($this->payload['priceInfo'] ?? [])->where('category', '!=', 'uitpas')->pluck('price');

        return $prices->isEmpty() ? null : (float) $prices->min();
    }

    // Voegt category, friends_going, my_status en mijn check-in en rating toe voor de app.
    public function withExtras(?User $user): static
    {
        static::addExtras(collect([$this]), $user);

        return $this;
    }

    // Hetzelfde voor een hele lijst events tegelijk: een paar queries voor de hele lijst
    // ipv 3 queries per event (dat was de N+1, 62 queries voor 1 pagina)
    public static function addExtras(Collection $events, ?User $user): void
    {
        $eventIds = $events->pluck('event_id');
        $friendIds = $user?->friendIds() ?? collect();

        $friendsGoing = UserEvent::query()
            ->whereIn('event_id', $eventIds)
            ->where('is_going', true)
            ->whereIn('user_id', $friendIds)
            ->with('user:id,name,avatar_url')
            ->get()
            ->groupBy('event_id');

        $myEntries = $user ? $user->userEvents()->whereIn('event_id', $eventIds)->get()->keyBy('event_id') : collect();

        foreach ($events as $event) {
            $friends = collect($friendsGoing->get($event->event_id))
                ->map(fn ($entry) => ['id' => $entry->user->id, 'name' => $entry->user->name, 'avatar' => $entry->user->avatar_url])
                ->values();
            $mine = $myEntries->get($event->event_id);

            $event->setAttribute('category', $event->category());
            $event->setAttribute('friends_going', $friends);
            $event->setAttribute('my_status', match (true) {
                (bool) $mine?->is_going => 'going',
                (bool) $mine?->is_saved => 'saved',
                default => null,
            });
            // apart, want bewaard EN going gaf my_status "going" en dan stond het hartje leeg
            $event->setAttribute('is_saved', $mine?->is_saved ?? false);
            $event->setAttribute('is_going', $mine?->is_going ?? false);
            $event->setAttribute('checked_in', $mine?->checked_in ?? false);
            $event->setAttribute('rating', $mine?->rating);
        }
    }
}
