#!/bin/sh
# Orbitask start-up on Vercel. Runs on every cold start, so keep it fast.
# Migrations do NOT run here: several instances can start at once. They run
# from the "Migrate production database" GitHub workflow instead.
set -e

# The Neon integration provides DATABASE_URL (pooled). Laravel reads DB_URL.
if [ -z "$DB_URL" ] && [ -n "$DATABASE_URL" ]; then
    export DB_URL="$DATABASE_URL"
fi

# Use the production domain for links in e-mails unless APP_URL is set by hand.
if [ -z "$APP_URL" ] && [ -n "$VERCEL_PROJECT_PRODUCTION_URL" ]; then
    export APP_URL="https://$VERCEL_PROJECT_PRODUCTION_URL"
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec frankenphp run --config /etc/caddy/Caddyfile
