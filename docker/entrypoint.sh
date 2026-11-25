#!/bin/sh
# TaskFlow entrypoint (Render).
# Runs on every container start, with Render's env vars already set.
# It does NOT seed demo data — run that once by hand (see DEPLOY.md).
set -e

# Render gives us the public URL after the first deploy; use it as APP_URL
# so links, Livewire and asset URLs are correct. Skip if already set.
if [ -n "$RENDER_EXTERNAL_URL" ] && [ -z "$APP_URL" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

# Apache must listen on Render's $PORT (default 80 locally).
PORT="${PORT:-80}"
sed -ri -e "s!Listen [0-9]+!Listen ${PORT}!g" /etc/apache2/ports.conf
sed -ri -e "s!<VirtualHost \*:[0-9]+>!<VirtualHost *:${PORT}>!g" \
    /etc/apache2/sites-available/000-default.conf

# Wait briefly for Neon to accept connections (it scales to zero when idle).
# If the DB is not up yet, the migrate below will fail and Render retries.
php artisan migrate --force --no-interaction

# Link public storage (harmless if it already exists) and warm the caches.
php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
