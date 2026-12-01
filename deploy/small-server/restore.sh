#!/usr/bin/env bash
# Restore a backup made by backup.sh. REPLACES the current database (and files).
#   ./restore.sh /var/backups/edutest/edutest-db-2026-12-01_0330.sql.gz [edutest-files-....tar.gz] [--yes]
set -euo pipefail
cd "$(dirname "$0")"

db_file=""
files_file=""
confirmed=false
for argument in "$@"; do
  case "$argument" in
    --yes) confirmed=true ;;
    *.sql.gz) db_file="$argument" ;;
    *.tar.gz) files_file="$argument" ;;
    *) echo "Unknown argument: $argument" >&2; exit 1 ;;
  esac
done

if [ -z "$db_file" ] || [ ! -f "$db_file" ]; then
  echo "Usage: ./restore.sh <edutest-db-*.sql.gz> [edutest-files-*.tar.gz] [--yes]" >&2
  exit 1
fi

if [ "$confirmed" != true ]; then
  read -r -p "This replaces the current database with $(basename "$db_file"). Type 'yes' to continue: " answer
  [ "$answer" = "yes" ] || { echo "Cancelled."; exit 1; }
fi

echo "==> Restoring the database"
gunzip -c "$db_file" | docker compose exec -T mysql sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" edutest 2>/dev/null'

if [ -n "$files_file" ]; then
  echo "==> Restoring uploaded files"
  docker compose exec -T api tar -xzf - -C /var/www/html/storage < "$files_file"
fi

echo "==> Clearing cached settings"
docker compose exec -T api php artisan cache:clear > /dev/null
echo "Restore finished."
