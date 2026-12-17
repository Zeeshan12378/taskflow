#!/bin/sh
# Orbitask start-up on Vercel. Runs on every cold start, so keep it fast.
# Pending migrations run here behind a Postgres advisory lock, so instances
# that start together wait for each other instead of migrating twice.
set -e

# The Neon integration provides DATABASE_URL (pooled, PgBouncer in transaction
# mode) and DATABASE_URL_UNPOOLED (direct). Laravel reads DB_URL. Use the direct
# connection: PHP's pdo_pgsql frees prepared statements with SQL DEALLOCATE,
# which PgBouncer does not support, and the failed DEALLOCATE aborts the open
# transaction (SQLSTATE 25P02), breaking the database cache and rate limiters.
if [ -z "$DB_URL" ]; then
    if [ -n "$DATABASE_URL_UNPOOLED" ]; then
        export DB_URL="$DATABASE_URL_UNPOOLED"
    elif [ -n "$DATABASE_URL" ]; then
        export DB_URL="$DATABASE_URL"
    fi
fi

# Use the production domain for links in e-mails unless APP_URL is set by hand.
if [ -z "$APP_URL" ] && [ -n "$VERCEL_PROJECT_PRODUCTION_URL" ]; then
    export APP_URL="https://$VERCEL_PROJECT_PRODUCTION_URL"
fi

# Migrations hold a Postgres advisory lock, which needs the direct connection.
# Preview deployments share the production database, so only production
# migrates: a pull request's migrations must not change live data before it
# is merged. Set MIGRATE_ON_PREVIEW=true if previews get their own database.
if [ "$VERCEL_ENV" = "preview" ] && [ "$MIGRATE_ON_PREVIEW" != "true" ]; then
    echo "Preview deployment: skipping migrations."
elif [ "$DEMO_DATA" = "true" ]; then
    php artisan app:prepare-database --demo --no-interaction
else
    php artisan app:prepare-database --no-interaction
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec frankenphp run --config /etc/caddy/Caddyfile
