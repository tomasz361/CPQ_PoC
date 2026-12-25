FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/site.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative && chmod +x docker/start.sh

ENV APP_ENV=prod APP_DEBUG=0 PORT=8080
EXPOSE 8080
CMD ["/app/docker/start.sh"]
