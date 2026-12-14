# syntax=docker/dockerfile:1

FROM serversideup/php:8.4-fpm-nginx AS base
WORKDIR /var/www/html
ENV SHOW_WELCOME_MESSAGE=false
# gd is required by PhpSpreadsheet (maatwebsite/excel).
USER root
RUN install-php-extensions gd
USER www-data

# Local development. docker compose bind-mounts the source over /var/www/html and
# keeps vendor/ in a named volume, which Docker seeds from this stage on first use.
FROM base AS development
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --prefer-dist \
    && composer dump-autoload --no-scripts

# Image that runs on Railway (and Cloud Run later). No dev dependencies.
# AUTORUN_LARAVEL_MIGRATION_SEED runs DatabaseSeeder after the migrations on every
# start: it only creates or updates the admin from ADMIN_EMAIL / ADMIN_PASSWORD.
# CACHE_STORE=file and SESSION_DRIVER=array keep the rate limiter and sessions off
# the database: every request would otherwise open a connection to Supabase.
# Secrets (APP_KEY, DB_URL, SENTRY_LARAVEL_DSN) and CORS_ALLOWED_ORIGINS come from the platform.
# SENTRY_ENVIRONMENT: the Railway service is staging; a production deploy overrides it.
FROM base AS production
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_MIGRATION_SEED=true \
    APP_ENV=production \
    SENTRY_ENVIRONMENT=staging \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=pgsql \
    CACHE_STORE=file \
    SESSION_DRIVER=array \
    MAIL_MAILER=smtp \
    MAIL_SCHEME=smtps \
    MAIL_HOST=smtp.resend.com \
    MAIL_PORT=465 \
    MAIL_USERNAME=resend \
    MAIL_FROM_ADDRESS=onboarding@resend.dev \
    MAIL_FROM_NAME="EVCS Licensees"
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --no-dev --optimize
