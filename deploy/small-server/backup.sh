#!/usr/bin/env bash
# Database dump + uploaded files (question images, imports) into BACKUP_DIR,
# keeping the last BACKUP_KEEP_DAYS days. setup-server.sh runs it daily at 03:30.
# A computer can download them automatically: windows/edutest-backup.ps1 with
# setup-backup-access.sh. A backup on the same disk does not survive losing the server.
set -euo pipefail
umask 077
cd "$(dirname "$0")"

backup_dir="${BACKUP_DIR:-/var/backups/edutest}"
keep_days="${BACKUP_KEEP_DAYS:-14}"
stamp="$(date +%Y-%m-%d_%H%M)"
mkdir -p "$backup_dir"
chmod 700 "$backup_dir"
# Readable (not writable) by the download account from setup-backup-access.sh.
share() { getent group edutest-backup > /dev/null && chgrp edutest-backup "$@" && chmod g+r "$@" || true; }
share "$backup_dir" && chmod g+x "$backup_dir"

db_file="$backup_dir/edutest-db-$stamp.sql.gz"
files_file="$backup_dir/edutest-files-$stamp.tar.gz"

docker compose exec -T mysql sh -c \
  'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --routines --no-tablespaces edutest 2>/dev/null' \
  | gzip > "$db_file.part"
gzip -t "$db_file.part"
mv "$db_file.part" "$db_file"
share "$db_file"

docker compose exec -T api tar -czf - -C /var/www/html/storage app > "$files_file.part"
gzip -t "$files_file.part"
mv "$files_file.part" "$files_file"
share "$files_file"

find "$backup_dir" -name 'edutest-*' -mtime +"$keep_days" -delete

echo "$(date -Is) backup ok: $(du -h "$db_file" | cut -f1) database, $(du -h "$files_file" | cut -f1) files -> $backup_dir"
