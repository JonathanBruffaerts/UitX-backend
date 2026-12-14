#!/bin/sh
set -e

PORT="${PORT:-10000}"
sed -i "s/Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"

# de db is postgres op render en blijft bewaard, dus enkel de 1e keer seeden
php artisan migrate --force
php artisan db:seed-once

php artisan storage:link
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache database

exec apache2-foreground
