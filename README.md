# UitX-backend

## Beschrijving

UitX-backend is de backend van UitX en biedt de serverlogica en gegevensdiensten voor de applicatie. De repository bevat de broncode, configuratie en documentatie die nodig zijn om het project lokaal te ontwikkelen en te onderhouden.

## Gebruikte bronnen

- [Laravel-documentatie](https://laravel.com/docs) - backend framework, routing, database, migraties en configuratie
- [Laravel Sanctum-documentatie](https://laravel.com/docs/13.x/sanctum) - API-authenticatie via tokens
- [Uitdatabank API-documentatie](https://docs.publiq.be/docs/uitdatabank) - evenementen-, locatie- en zoekgegevens
- [Publiq Search API-referentie](https://docs.publiq.be/docs/uitdatabank/entry-api/reference/search-api) - zoeken en filteren van evenementen
- [Expo Push Notifications-documentatie](https://docs.expo.dev/push-notifications/overview/) - pushmeldingen naar mobiele apparaten
- [Pest-documentatie](https://pestphp.com/docs) - PHP-tests voor de backend
- [Vite-documentatie](https://vite.dev/guide/) - frontend asset-building
- [Tailwind CSS-documentatie](https://tailwindcss.com/docs) - styling van de webassets

## AI gebruikt voor
- fix: zoeken zonder hoofdletters ook op postgres
- fix: avatar_url nie meer via PATCH /me
- fix: nederlandse melding bij foute of bestaande mail
- fix: token verloopt na 30 dagen
- fix: temp map doorgeven aan artisan serve, anders lukt uploaden nie op windows
- fix: timeout op expo push
- fix: zoeken op gent nie meer alleen rond brussel
- fix: datums van expo's en reeksen elke nacht verversen
- fix: n+1 in withExtras weg, extras voor heel de lijst in 1 keer
- fix: array params geven 422 ipv 500
- fix: 500 bij terugval op windows, index op start_date
- fix: push token niet meer volledig in de log
- fix: rij niet meer wissen bij ik ga uit, anders kwam dezelfde push opnieuw
- fix: push verandert updated_at niet meer
- fix: morgen push enkel voor events van morgen
- fix: rating push pas na het einde
- fix: timezone, oude events weg, refresh en push
- Prepare UiTdatabank service, extend seed data and fix check-in
- fix: uitdatabank service, seed data en checkin

