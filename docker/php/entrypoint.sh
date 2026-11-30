#!/bin/sh
# Start a WorkDesk container. The same image runs three roles, chosen by CONTAINER_ROLE:
#   app       – PHP-FPM for web requests; runs database migrations first (the default)
#   queue     – the queue worker that sends notifications and emails
#   scheduler – runs scheduled tasks such as the SLA breach check every minute
set -e

cd /var/www/html
export PHP_FPM_MAX_CHILDREN="${PHP_FPM_MAX_CHILDREN:-20}"

# A fresh storage volume starts empty; make sure Laravel's folders exist.
mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: docker compose run --rm app php artisan key:generate --show" >&2
    exit 1
fi

echo "Waiting for the database at ${DB_HOST}:${DB_PORT:-5432}..."
until php -r '
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT") ?: 5432, getenv("DB_DATABASE"));
    try { new PDO($dsn, getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]); } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
    sleep 2
done

ROLE="${CONTAINER_ROLE:-app}"

if [ "$ROLE" = "app" ]; then
    # Only this container migrates, so no lock is needed (the cache table may not exist yet on a first install).
    php artisan migrate --force
else
    # Workers wait until the app container has finished migrating.
    # `--pending=1` exits with 1 while migrations are pending, or before the migrations table exists.
    until php artisan migrate:status --pending=1 --no-ansi >/dev/null 2>&1; do
        echo "Waiting for migrations..."
        sleep 5
    done
fi

php artisan optimize --no-ansi

case "$ROLE" in
    app)
        exec "$@"
        ;;
    queue)
        exec php artisan queue:work --tries=3 --backoff=10 --max-time=3600 --sleep=3 --no-ansi
        ;;
    scheduler)
        exec php artisan schedule:work --no-ansi
        ;;
    *)
        echo "Unknown CONTAINER_ROLE: $ROLE" >&2
        exit 1
        ;;
esac
