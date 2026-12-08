# syntax=docker/dockerfile:1

FROM serversideup/php:8.4-fpm-nginx AS base
WORKDIR /var/www/html
ENV SHOW_WELCOME_MESSAGE=false

# Local development. docker compose bind-mounts the source over /var/www/html and
# keeps vendor/ in a named volume, which Docker seeds from this stage on first use.
FROM base AS development
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --prefer-dist \
    && composer dump-autoload --no-scripts

# Image that runs on Railway (and Cloud Run later). No dev dependencies.
FROM base AS production
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --no-dev --optimize
