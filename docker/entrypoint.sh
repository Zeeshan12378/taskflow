#!/bin/sh
# Orbitask entrypoint (Render).
# Runs on every container start, with Render's environment variables set.
set -e

# Use Render's public URL as APP_URL unless one is set by hand.
if [ -n "$RENDER_EXTERNAL_URL" ] && [ -z "$APP_URL" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

# Render's generateValue makes a bare base64 key (44 characters). Laravel only
# decodes it when it starts with "base64:".
if [ "${#APP_KEY}" -eq 44 ]; then
    export APP_KEY="base64:${APP_KEY}"
fi

# Apache must listen on Render's $PORT (80 by default elsewhere).
PORT="${PORT:-80}"
APACHE_DIR="${APACHE_CONFDIR:-/etc/apache2}"
sed -ri -e "s!^Listen [0-9]+!Listen ${PORT}!" "${APACHE_DIR}/ports.conf"
sed -ri -e "s!<VirtualHost \*:[0-9]+>!<VirtualHost *:${PORT}>!" \
    "${APACHE_DIR}/sites-available/000-default.conf"

# Neon sleeps when idle, so give the database a few chances to wake up.
attempt=1
until php artisan migrate --force --no-interaction; do
    if [ "$attempt" -ge 5 ]; then
        echo "Database migration failed after ${attempt} attempts." >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    echo "Migration failed, retrying in 3 seconds (attempt ${attempt} of 5)." >&2
    sleep 3
done

php artisan storage:link --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Demo data is optional, so a failure here must not stop the site.
if [ "$DEMO_DATA" = "true" ]; then
    php artisan db:seed --class=DemoSeeder --force --no-interaction \
        || echo "Demo data could not be loaded." >&2
fi

# The commands above run as root. Apache runs as www-data and must be able to
# write compiled views, cache files and logs.
chown -R www-data:www-data storage bootstrap/cache

# Task notifications are sent from the queue. Render's free plan has no
# separate worker service, so run one beside Apache and restart it whenever it
# exits (it stops itself every hour or at 128 MB to keep memory in check).
if [ "${QUEUE_CONNECTION:-database}" != "sync" ]; then
    (
        while true; do
            su -s /bin/sh www-data -c "php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=128 --no-interaction" \
                || echo "Queue worker stopped, restarting." >&2
            sleep 2
        done
    ) &
fi

exec "$@"
