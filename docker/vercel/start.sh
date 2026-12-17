#!/bin/sh
# Orbitask start-up on Vercel. Runs on every cold start, so keep it fast.
# Pending migrations run here behind a Postgres advisory lock, so instances
# that start together wait for each other instead of migrating twice.
set -e

# The Neon integration provides DATABASE_URL (pooled). Laravel reads DB_URL.
if [ -z "$DB_URL" ] && [ -n "$DATABASE_URL" ]; then
    export DB_URL="$DATABASE_URL"
fi

# Use the production domain for links in e-mails unless APP_URL is set by hand.
if [ -z "$APP_URL" ] && [ -n "$VERCEL_PROJECT_PRODUCTION_URL" ]; then
    export APP_URL="https://$VERCEL_PROJECT_PRODUCTION_URL"
fi

# Migrate over the direct (unpooled) connection: advisory locks need a session.
MIGRATE_URL="${DATABASE_URL_UNPOOLED:-$DB_URL}"
if [ "$DEMO_DATA" = "true" ]; then
    DB_URL="$MIGRATE_URL" php artisan app:prepare-database --demo --no-interaction
else
    DB_URL="$MIGRATE_URL" php artisan app:prepare-database --no-interaction
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec frankenphp run --config /etc/caddy/Caddyfile
