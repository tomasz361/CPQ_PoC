FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends unzip libpq-dev \
 && docker-php-ext-install pdo_pgsql && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/site.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY . .

# Only /tmp is written to while running, apart from the SQLite file when there is no DATABASE_URL.
ENV APP_ENV=prod APP_DEBUG=0 APP_SHARE_DIR=/tmp/app PORT=80 \
    APACHE_RUN_DIR=/tmp APACHE_LOCK_DIR=/tmp APACHE_PID_FILE=/tmp/apache2.pid
RUN composer dump-autoload --no-dev --classmap-authoritative && chmod +x docker/start.sh \
 && echo 'Listen ${PORT}' > /etc/apache2/ports.conf \
 && APP_SECRET=build-only php bin/console cache:warmup
EXPOSE 80
CMD ["/app/docker/start.sh"]
