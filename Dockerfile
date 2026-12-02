FROM php:8.5-cli

# unzip: Composer package extraction. pcntl: graceful shutdown on SIGINT/SIGTERM.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

COPY . .
# var/ is excluded from the build context but holds the default output file and database.
RUN composer dump-autoload --optimize \
    && mkdir -p /app/var

CMD ["php", "bin/server.php"]
