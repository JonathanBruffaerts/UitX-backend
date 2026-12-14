#!/bin/sh
set -e

PORT="${PORT:-10000}"
sed -i "s/Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"

# render gratis = schijf leeg bij elke start, dus elke keer een verse db met events van volgende week
if [ "$DEMO_RESET" = "true" ]; then
	rm -f database/database.sqlite
	touch database/database.sqlite
	php artisan migrate --force --seed
fi

php artisan storage:link
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache database

exec apache2-foreground
