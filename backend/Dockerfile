FROM php:8.4-apache

RUN apt-get update \
	&& apt-get install -y --no-install-recommends git unzip libpq-dev \
	&& docker-php-ext-install pdo_pgsql \
	&& rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
	&& sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
	&& a2enmod rewrite

WORKDIR /var/www/html

COPY composer.json composer.lock ./
# met dev: de seeders gebruiken factories en die hebben faker nodig
RUN composer install --no-interaction --no-scripts --prefer-dist

COPY . .
RUN composer dump-autoload --optimize \
	&& chown -R www-data:www-data storage bootstrap/cache database

CMD ["sh", "docker/start.sh"]
