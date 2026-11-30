#!/bin/sh
# Back up the WorkDesk database and uploaded files into ./backups (or the folder given as the first argument).
#
#   ./docker/backup.sh                 # writes backups/workdesk-YYYYmmdd-HHMMSS.{sql.gz,storage.tar.gz}
#   ./docker/backup.sh /mnt/backups
#
# Schedule it with cron, e.g. every night at 02:00:
#   0 2 * * * cd /opt/workdesk && ./docker/backup.sh >> /var/log/workdesk-backup.log 2>&1
set -e

cd "$(dirname "$0")/.."

target="${1:-backups}"
stamp="$(date +%Y%m%d-%H%M%S)"
mkdir -p "$target"

echo "==> Database"
docker compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner' | gzip > "$target/workdesk-$stamp.sql.gz"

echo "==> Uploaded files (attachments, voice notes, profile photos)"
docker compose exec -T app tar -czf - -C /var/www/html/storage app > "$target/workdesk-$stamp.storage.tar.gz"

echo "Saved to $target/workdesk-$stamp.*"
