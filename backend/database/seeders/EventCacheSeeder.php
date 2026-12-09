<?php

namespace Database\Seeders;

use App\Models\EventCache;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

// Nepevents, alleen voor de tests. De echte seed (DatabaseSeeder) haalt echte events bij publiq.
class EventCacheSeeder extends Seeder
{
    // Categorie (eventtype-term) per sleutel: id en label uit de taxonomie van de UiTdatabank.
    private const CATEGORIES = [
        'concert' => ['0.50.4.0.0', 'Concert'],
        'expo' => ['0.0.0.0.0', 'Tentoonstelling'],
        'theater' => ['0.55.0.0.0', 'Theatervoorstelling'],
        'film' => ['0.50.6.0.0', 'Film'],
        'nightlife' => ['0.49.0.0.0', 'Party of fuif'],
        'festival' => ['0.5.0.0.0', 'Festival'],
        'markt' => ['0.37.0.0.0', 'Markt, braderie of kermis'],
        'workshop' => ['0.3.1.0.0', 'Lessenreeks'],
    ];

    public function run(): void
    {
        $today = now();
        $saturday = now()->next(Carbon::SATURDAY);
        $sunday = now()->next(Carbon::SUNDAY);

        // titel, categorie, locatie, straat, postcode, stad, lat, lng, start, uren, prijzen, leeftijd, organisator, unsplash-foto, beschrijving, ticketlink (standaard true)
        $events = [
            ['Brussels Bass Night', 'nightlife', 'Fuse', 'Blaesstraat 208', '1000', 'Brussel', 50.8383, 4.3468, $today->copy()->addHours(4), 6, [16], '18-', 'Fuse Brussels', 'photo-1514525253161-7a46d19cd819', 'Een nacht vol drum and bass en UK garage met lokale Brusselse DJs.'],
            ['Open Mic Comedy', 'theater', 'Beursschouwburg', 'Auguste Ortsstraat 20-28', '1000', 'Brussel', 50.8486, 4.3478, $today->copy()->addHours(5), 3, [5], '16-', 'Beursschouwburg', 'photo-1585699324551-f6c309eedeca', 'Zes opkomende comedians testen nieuw materiaal.'],
            ['Jazz in de Marollen', 'concert', 'Jazz Station', 'Leuvensesteenweg 193', '1030', 'Schaarbeek', 50.8531, 4.3764, now()->addDay()->setTime(20, 0), 3, [8, 25], '12-', 'Jazz Station', 'photo-1415201364774-f6f0bb35f28f', 'Live jazz van jonge Belgische muzikanten.'],
            ['Filmavond: Korte Films', 'film', 'Cinema Galeries', 'Galerij van de Koningin 6', '1000', 'Brussel', 50.8477, 4.3547, now()->addDay()->setTime(19, 30), 2, [8], '14-', 'Cinema Galeries', 'photo-1489599849927-2ee91cede3ba', 'Een avond met korte films van Brusselse studenten.'],
            ['Digital Mirrors', 'expo', 'Kanal', 'Sainctelettesquare 21', '1000', 'Brussel', 50.8589, 4.3485, $saturday->copy()->setTime(11, 0), 8, [0], '-', 'Kanal Centre Pompidou', 'photo-1518998053901-5348d3961a04', 'Interactieve licht en video installaties.'],
            ['Vintage Markt en Vinyl', 'markt', 'Bozar Plein', 'Ravensteinstraat 23', '1000', 'Brussel', 50.8441, 4.3612, $saturday->copy()->setTime(12, 0), 6, [0], '-', 'Brussels Vintage', 'photo-1483412033650-1015ddeb83d1', 'Tweedehands streetwear, platen en koffie.'],
            ['Streetfood Festival', 'festival', 'Park van Brussel', 'Wetstraat 1', '1000', 'Brussel', 50.8467, 4.3633, $sunday->copy()->setTime(12, 0), 8, [5, 40], '-', 'Streetfood Belgium', 'photo-1555939594-58d7cb561ad1', 'Eten uit de hele wereld en live muziek.'],
            ['Silent Disco', 'nightlife', 'Mirano', 'Vlaamsesteenweg 26', '1000', 'Brussel', 50.8556, 4.3482, $saturday->copy()->setTime(22, 0), 6, [10], '18-', 'Mirano Club', 'photo-1470225620780-dba8ba36b745', 'Dans met een koptelefoon op drie verschillende kanalen.'],
            ['Indie Showcase', 'concert', 'Ancienne Belgique', 'Anspachlaan 110', '1000', 'Brussel', 50.8474, 4.3490, now()->addDays(4)->setTime(20, 0), 4, [14], '12-', 'AB Concerts', 'photo-1501386761578-eac5c94b800a', 'Drie Belgische indiebands op een avond.'],
            ['Lino Workshop', 'workshop', 'Maison Pelgrims', 'Vlamingenstraat 1', '1000', 'Brussel', 50.8431, 4.3466, now()->addDays(5)->setTime(14, 0), 3, [25], '16-', 'Atelier Pelgrims', 'photo-1513364776144-60967b0f800f', 'Leer linosnede en maak je eigen poster.'],
            ['Brussels Short Film Festival', 'festival', 'Flagey', 'Heilig Kruisplein', '1050', 'Elsene', 50.8274, 4.3727, now()->addDays(8)->setTime(18, 0), 5, [8, 15], '12-', 'Flagey', 'photo-1536440136628-849c177e76a1', 'Korte films van jonge makers uit heel Europa.'],
            ['Theater: De Stad Ademt', 'theater', 'KVS', 'Arduinkaai 7', '1000', 'Brussel', 50.8512, 4.3449, now()->addDays(10)->setTime(20, 0), 2, [8, 22], '14-', 'KVS', 'photo-1503095396549-807759245b35', 'Een voorstelling over jong zijn in Brussel.'],
            ['Foto Expo: Brussel Bij Nacht', 'expo', 'Hallen van Schaarbeek', 'Koningsstraat 22', '1030', 'Schaarbeek', 50.8564, 4.3685, now()->addDays(12)->setTime(10, 0), 8, [5], '-', 'Hallen van Schaarbeek', 'photo-1477959858617-67f85cf4f1df', 'Zwart wit foto\'s van de stad na middernacht.'],
            ['Hip Hop Night', 'concert', 'Botanique', 'Koningsstraat 236', '1210', 'Sint-Joost-ten-Node', 50.8549, 4.3665, now()->addDays(15)->setTime(20, 30), 4, [18], '14-', 'Botanique', 'photo-1429962714451-bb934ecdc4ec', 'Lokale rappers en een gastoptreden uit Parijs.'],
            ['Kleine Markt Zuid', 'markt', 'Zuidmarkt', 'Fonsnylaan', '1060', 'Sint-Gillis', 50.8352, 4.3359, now()->addDays(18)->setTime(9, 0), 6, [0], '-', 'Zuidmarkt', 'photo-1488459716781-31db52582fe9', 'Verse producten, kleren en streetfood.'],
            ['Videomaking Workshop', 'workshop', 'Passa Porta', 'Dansaertstraat 46', '1000', 'Brussel', 50.8523, 4.3471, now()->addDays(21)->setTime(13, 0), 4, [20], '16-', 'Passa Porta', 'photo-1492691527719-9d1e07e534b4', 'Maak met je gsm een korte film in een namiddag.'],
            ['Rooftop Party', 'nightlife', 'Mima Rooftop', 'Ribaucourtstraat 15', '1080', 'Molenbeek', 50.8564, 4.3414, now()->addDays(25)->setTime(21, 0), 5, [12], '18-', 'Mima', 'photo-1492684223066-81342ee5ff30', 'House en disco met zicht op Brussel.'],
            ['Cinema Paradiso Openlucht', 'film', 'Parc du Cinquantenaire', 'Jubelpark 1', '1000', 'Brussel', 50.8404, 4.3931, now()->addDays(30)->setTime(21, 30), 3, [0], '-', 'Cinema Nova', 'photo-1440404653325-ab127d49abc1', 'Gratis filmavond in het park. Neem een deken mee.'],
            ['Brussels Summer Beats', 'festival', 'Tour and Taxis', 'Havenlaan 86C', '1000', 'Brussel', 50.8630, 4.3447, now()->addDays(40)->setTime(14, 0), 9, [8, 40], '14-', 'Beats Brussels', 'photo-1459749411175-04bf5292ceea', 'Een dag lang dj-sets en live bands op twee podia.'],
            ['Schilderen met Jongeren', 'workshop', 'Jeugdhuis Elzenhof', 'Elsensesteenweg 22', '1050', 'Elsene', 50.8334, 4.3685, now()->addDays(50)->setTime(15, 0), 3, [5], '12-', 'Elzenhof', 'photo-1513364776144-60967b0f800f', 'Schilderen met acryl, materiaal inbegrepen.'],
            ['Modern Dans Avond', 'theater', 'Les Halles', 'Koninklijke Sint-Mariastraat 22A', '1030', 'Schaarbeek', 50.8559, 4.3606, now()->addDays(55)->setTime(20, 0), 2, [10, 28], '14-', 'Les Halles', 'photo-1518834107812-67b0b7c58434', 'Hedendaagse dans door een jong collectief.'],
            // Zoals de mail van publiq: foto, prijs en ticketlink zijn niet verplicht.
            ['Poezie op het Plein', 'concert', 'Muntplein', 'Muntplein', '1000', 'Brussel', 50.8497, 4.3533, now()->addDays(60)->setTime(19, 0), 2, [], '-', 'Brusselse Dichters', 'photo-1415201364774-f6f0bb35f28f', 'Dichters en muzikanten op het plein. Geen prijs ingevuld.'],
            ['Graffiti Workshop', 'workshop', 'Recyclart', 'Ursulinenstraat 25', '1000', 'Brussel', 50.8417, 4.3449, now()->addDays(65)->setTime(14, 0), 3, [10], '14-', 'Recyclart', 'photo-1513364776144-60967b0f800f', 'Leer spuiten met een lokale artiest. Geen ticketlink.', false],
            ['Event Zonder Foto', 'film', 'Cinema Nova', 'Arenbergstraat 3', '1000', 'Brussel', 50.8468, 4.3561, now()->addDays(70)->setTime(20, 0), 2, [6], '-', 'Cinema Nova', null, 'Dit event heeft geen foto en mag nooit zichtbaar zijn.'],
        ];

        foreach ($events as $index => $row) {
            [$title, $category, $venue, $street, $postalCode, $city, $latitude, $longitude, $start, $hours, $prices, $age, $organizer, $photo, $description, $hasTicket] = $row + [15 => true];

            $eventId = sprintf('9f1b4c20-8a11-4d3e-9c01-%012d', $index + 1);
            $end = $start->copy()->addHours($hours);
            [$termId, $termLabel] = self::CATEGORIES[$category];

            EventCache::withoutGlobalScopes()->updateOrCreate(['event_id' => $eventId], [
                'title' => $title,
                'location_name' => $venue,
                'address' => "{$street}, {$postalCode} {$city}",
                'city' => $city,
                'start_date' => $start,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'payload' => array_filter([
                    '@id' => "https://io-test.uitdatabank.be/event/{$eventId}",
                    'name' => ['nl' => $title],
                    'description' => ['nl' => $description],
                    'startDate' => $start->toIso8601String(),
                    'endDate' => $end->toIso8601String(),
                    'image' => $photo ? "https://images.unsplash.com/{$photo}?w=1080" : null,
                    'terms' => [['id' => $termId, 'label' => $termLabel, 'domain' => 'eventtype']],
                    'typicalAgeRange' => $age,
                    'organizer' => ['name' => ['nl' => $organizer]],
                    'location' => [
                        'name' => ['nl' => $venue],
                        'address' => ['nl' => [
                            'streetAddress' => $street,
                            'postalCode' => $postalCode,
                            'addressLocality' => $city,
                            'addressCountry' => 'BE',
                        ]],
                        'geo' => ['latitude' => $latitude, 'longitude' => $longitude],
                    ],
                    'priceInfo' => $prices ? array_map(fn ($price, $i) => [
                        'category' => $i === 0 ? 'base' : 'tariff',
                        'name' => ['nl' => $i === 0 ? 'Basistarief' : 'Tarief '.($i + 1)],
                        'price' => (float) $price,
                        'priceCurrency' => 'EUR',
                    ], $prices, array_keys($prices)) : null,
                    'bookingInfo' => $hasTicket ? [
                        'url' => 'https://www.visit.brussels/nl',
                        'urlLabel' => ['nl' => ($prices[0] ?? null) === 0 ? 'Meer info' : 'Koop tickets'],
                    ] : null,
                ]),
                'cached_at' => now(),
            ]);
        }
    }
}
