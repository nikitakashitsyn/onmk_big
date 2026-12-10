#!/bin/sh
set -eu

mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/testing \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

if [ "${1:-}" = "apache2-foreground" ]; then
    if [ -z "${APP_KEY:-}" ]; then
        KEY_FILE="/var/www/html/storage/framework/.app_key"
        if [ -f "$KEY_FILE" ]; then
            APP_KEY="$(cat "$KEY_FILE")"
        else
            APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
            printf '%s' "$APP_KEY" > "$KEY_FILE"
            chmod 600 "$KEY_FILE"
            echo "[onmk] WARNING: APP_KEY is not set; generated fallback key in storage/framework/.app_key. Set APP_KEY in .env for production." >&2
        fi
        export APP_KEY
    fi

    if [ ! -L /var/www/html/public/storage ]; then
        rm -rf /var/www/html/public/storage
        php /var/www/html/artisan storage:link --force
    fi

    if [ "${DB_CONNECTION:-mysql}" = "mysql" ] && [ -n "${DB_HOST:-}" ]; then
        echo "[onmk] Waiting for MySQL at ${DB_HOST}:${DB_PORT:-3306}..."
        MAX_TRIES=30
        TRY=0
        until php -r '
            $dsn = sprintf("mysql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT") ?: "3306", getenv("DB_DATABASE") ?: "");
            try {
                new PDO($dsn, getenv("DB_USERNAME") ?: "", getenv("DB_PASSWORD") ?: "", [PDO::ATTR_TIMEOUT => 3]);
                exit(0);
            } catch (Throwable $e) {
                exit(1);
            }
        ' >/dev/null 2>&1; do
            TRY=$((TRY + 1))
            if [ "$TRY" -ge "$MAX_TRIES" ]; then
                echo "[onmk] ERROR: MySQL at ${DB_HOST}:${DB_PORT:-3306} is unavailable." >&2
                exit 1
            fi
            sleep 2
        done
    fi

    php /var/www/html/artisan config:clear >/dev/null 2>&1 || true
    php /var/www/html/artisan config:cache
    php /var/www/html/artisan livewire:discover >/dev/null 2>&1 || true

    if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
        php /var/www/html/artisan migrate --force
    fi

    chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
fi

exec "$@"
