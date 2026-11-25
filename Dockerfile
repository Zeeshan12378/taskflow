# TaskFlow — Render (free) + Neon Postgres
# Multi-stage: Node builds Vite assets, Composer installs PHP deps,
# final image is PHP 8.3 + Apache serving Laravel's public/ directory.
# No APP_KEY / DB password is baked into this image — Render supplies
# all secrets as environment variables at runtime.

# ---------- Stage 1: frontend assets ----------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources resources/
COPY vite.config.js ./
COPY public public/
RUN npm run build

# ---------- Stage 2: PHP dependencies ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress \
    --optimize-autoloader --no-scripts

# ---------- Stage 3: runtime ----------
FROM php:8.3-apache-bookworm

# System deps + PHP extensions Laravel 13 needs, plus pdo_pgsql for Neon.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libpq-dev libpng-dev \
        libonig-dev libxml2-dev curl ca-certificates \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pgsql bcmath intl zip gd mbstring exif pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Apache: serve Laravel's public/ folder, allow .htaccess, listen on $PORT.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!Listen 80!Listen ${PORT:-80}!g' /etc/apache2/ports.conf \
    && sed -ri -e 's!<VirtualHost \*:80>!<VirtualHost *:${PORT:-80}>!g' \
        /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

# App code (vendor + built assets copied from the earlier stages).
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

# Writable Laravel dirs. No .env file is copied in — Render provides env vars.
RUN mkdir -p storage/framework/cache storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
