<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

#[Fillable(['event_id', 'title', 'location_name', 'address', 'city', 'start_date', 'latitude', 'longitude', 'payload', 'cached_at'])]
class EventCache extends Model
{
    protected $table = 'events_cache';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    // Events zonder foto tonen we nergens, ook niet als ze toch in de cache staan.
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
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:sP');
    }

    // Voorbij als het einde (of, zonder einde, het begin) voor nu ligt.
    public function isOver(): bool
    {
        $end = isset($this->payload['endDate']) ? Carbon::parse($this->payload['endDate']) : $this->start_date;

        return $end !== null && $end->isPast();
    }

    // Categorie uit de eventtype-term van de UiTdatabank, op basis van het label.
    public function category(): string
    {
        $terms = collect($this->payload['terms'] ?? [])->where('domain', 'eventtype');
        $label = mb_strtolower($terms->pluck('label')->implode(' '));

        $words = [
            'workshop' => ['cursus', 'workshop'],
            'markt' => ['markt', 'braderie'],
            'nightlife' => ['party', 'fuif', 'club'],
            'film' => ['film', 'cinema'],
            'expo' => ['tentoonstelling', 'expo'],
            'theater' => ['theater', 'dans', 'voorstelling', 'comedy'],
            'concert' => ['concert', 'muziek'],
        ];

        foreach ($words as $category => $list) {
            if (Str::contains($label, $list)) {
                return $category;
            }
        }

        return 'festival';
    }

    // Laagste prijs uit priceInfo (zonder uitpas, net als de app), of null als er geen prijs is.
    public function minPrice(): ?float
    {
        $prices = collect($this->payload['priceInfo'] ?? [])->where('category', '!=', 'uitpas')->pluck('price');

        return $prices->isEmpty() ? null : (float) $prices->min();
    }

    // Voegt category, friends_going en my_status toe voor de app.
    public function withExtras(?User $user): static
    {
        $friendIds = $user?->friendIds() ?? collect();

        $friends = UserEvent::query()
            ->where('event_id', $this->event_id)
            ->where('is_going', true)
            ->whereIn('user_id', $friendIds)
            ->with('user:id,name,avatar_url')
            ->get()
            ->map(fn ($entry) => ['id' => $entry->user->id, 'name' => $entry->user->name, 'avatar' => $entry->user->avatar_url])
            ->values();

        $mine = $user ? UserEvent::where('user_id', $user->id)->where('event_id', $this->event_id)->first() : null;

        $this->setAttribute('category', $this->category());
        $this->setAttribute('friends_going', $friends);
        $this->setAttribute('my_status', $mine?->is_going ? 'going' : ($mine?->is_saved ? 'saved' : null));

        return $this;
    }
}
