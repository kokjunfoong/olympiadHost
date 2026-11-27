#!/bin/sh
set -e
cd /var/www/html

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/app/public storage/logs

# One generated key for all containers, kept in the storage volume, unless APP_KEY is set.
if [ -z "$APP_KEY" ]; then
    keyfile=storage/app/.app_key
    [ -s "$keyfile" ] || echo "base64:$(php -r 'echo base64_encode(random_bytes(32));')" > "$keyfile"
    APP_KEY="$(cat "$keyfile")"
    export APP_KEY
fi

if [ "$OLYM_INIT" = "true" ]; then
    echo "Waiting for the database at ${DB_HOST}:${DB_PORT:-3306}..."
    tries=0
    until php -r '
        try {
            new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
        } catch (Throwable $e) { exit(1); }
    '; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "Database not reachable after 60 tries." >&2
            exit 1
        fi
        sleep 2
    done

    rm -f storage/app/.ready
    php artisan migrate --force
    if [ "$DEMO_SEED" = "true" ]; then
        php artisan olym:simulate --countries="${DEMO_COUNTRIES:-4}" --students="${DEMO_STUDENTS:-5}" --fresh --force
    fi
    php artisan config:cache
    php artisan view:cache
    touch storage/app/.ready
elif [ "$1" != "php-fpm" ]; then
    echo "Waiting for the app container to finish starting..."
    until [ -f storage/app/.ready ]; do sleep 2; done
fi

exec "$@"
