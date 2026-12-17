# Orbitask: Render (free) + Neon Postgres
#
# base    PHP 8.4 + Apache with the extensions the app needs
# vendor  Composer packages, installed on that same PHP so versions are checked
# assets  Vite/Tailwind build
# final   base + app code + vendor + built assets
#
# No APP_KEY or database password is baked into the image. Render supplies
# every secret as an environment variable when the container starts.

# ---------- Stage 1: PHP + Apache ----------
# composer.lock needs PHP 8.4.1 or newer.
FROM php:8.4-apache-bookworm AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libpq-dev libpng-dev \
        libonig-dev libxml2-dev curl ca-certificates \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pgsql bcmath intl zip gd mbstring exif pcntl opcache \
    && a2enmod rewrite headers \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "upload_max_filesize = 8M\npost_max_size = 10M\n" > "$PHP_INI_DIR/conf.d/uploads.ini" \
    && rm -rf /var/lib/apt/lists/*

# ---------- Stage 2: PHP dependencies ----------
FROM base AS vendor
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction \
    --no-progress --optimize-autoloader --no-scripts

# ---------- Stage 3: frontend assets ----------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources resources/
COPY vite.config.js ./
COPY public public/
# app.css also scans Laravel's pagination views for Tailwind classes.
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination \
    vendor/laravel/framework/src/Illuminate/Pagination
RUN npm run build

# ---------- Stage 4: runtime ----------
FROM base

# Serve Laravel's public/ folder. The port is set in entrypoint.sh, because
# Render only provides $PORT when the container starts.
RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' \
        /etc/apache2/sites-available/000-default.conf

# The free plan has 512 MB of memory, so cap the number of Apache workers.
COPY docker/apache-mpm.conf /etc/apache2/mods-available/mpm_prefork.conf

WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

RUN mkdir -p storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
