# Stappenplan: UitX-backend opstarten en publiceren

De backend is gebouwd met Laravel. De Laravel-app staat in de map `backend`; voer de onderstaande commando's uit vanuit die map.

## 1. Controleer de projectstatus

Open een terminal in de repositoryroot en controleer of er lokale wijzigingen of mergeconflicten zijn:

```powershell
git status
```

Los eventuele mergeconflicten op voordat je verdergaat.

## 2. Installeer de benodigdheden

Installeer PHP 8.3 of hoger, Composer en Node.js met npm. Controleer de versies:

```powershell
php --version
composer --version
node --version
npm --version
```

Ga daarna naar de Laravel-app:

```powershell
cd backend
```

## 3. Installeer dependencies en stel de omgeving in

Installeer de PHP-dependencies en maak een lokale omgevingsconfiguratie:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Pas `.env` aan voor je lokale omgeving. Bewaar geheime waarden alleen in `.env`; commit of deel dit bestand niet.

## 4. Maak de database klaar

De lokale configuratie gebruikt standaard SQLite. Als `database/database.sqlite` nog niet bestaat, maak die aan:

```powershell
New-Item -ItemType File -Path database/database.sqlite
```

Voer de migraties uit:

```powershell
php artisan migrate
```

## 5. Bouw de webassets en start de backend

Installeer de JavaScript-dependencies en bouw de assets:

```powershell
npm install
npm run build
```

Start vervolgens de lokale Laravel-server:

```powershell
php artisan serve
```

De API is lokaal doorgaans bereikbaar op `http://127.0.0.1:8000/api`. Laat deze terminal open zolang je de backend gebruikt. `php artisan serve` is alleen bedoeld voor ontwikkeling, niet voor productie.

## 6. Verbind en controleer de app

Stel in de frontend `EXPO_PUBLIC_API_URL` in op het bereikbare API-adres, inclusief `/api`. Gebruik voor lokaal testen bijvoorbeeld `http://192.168.1.25:8000/api` en vervang het IP-adres door dat van de computer waarop Laravel draait. Een fysieke telefoon en de computer moeten op hetzelfde netwerk zitten.

Controleer daarna of publieke API-routes, zoals `/api/events`, gegevens teruggeven en test de functies waarvoor een account of token nodig is.

Voer de backendtests uit met:

```powershell
composer test
```

## 7. Host de backend voor productie

**Voor productie moet de backend op een server of hostingplatform worden gehost.** Een backend die alleen op de ontwikkelcomputer draait, is niet bereikbaar voor gebruikers van de gepubliceerde app. Gebruik geen `php artisan serve` als productiehost.

1. Kies een hostingomgeving die de vereiste PHP-versie en Laravel-applicaties ondersteunt. Stel ook een productiegeschikte database in met persistente opslag.
2. Deploy de inhoud van de map `backend` en configureer de webserver om Laravel's `public`-map als document root te gebruiken.
3. Stel productievariabelen in via het hostingplatform, niet via een gecommit `.env`-bestand. Gebruik onder meer een unieke `APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, de juiste `APP_URL`, databasegegevens en geldige externe API-configuratie.
4. Configureer HTTPS, toegangsrechten voor `storage` en `bootstrap/cache`, back-ups van de database en logging/monitoring.
5. Voer tijdens de release de dependencies, assetbuild en database-updates uit:

   ```powershell
   composer install --no-dev --optimize-autoloader
   npm install
   npm run build
   php artisan migrate --force
   php artisan optimize
   ```

6. Stel in de frontend voor de productiebuild `EXPO_PUBLIC_API_URL` in op het HTTPS-adres van de gehoste backend, bijvoorbeeld `https://api.voorbeeld.nl/api`. Bouw en publiceer daarna de frontend opnieuw.
7. Test de API via het publieke HTTPS-adres en controleer de werking van authenticatie, databaseverbinding en eventuele achtergrondtaken.
