#!/usr/bin/env bash
# Quick health report; run it after a deploy and a few days before an exam period.
set -uo pipefail
cd "$(dirname "$0")"

domain="$(grep -E '^DOMAIN=' .env | cut -d= -f2-)"
url="${CHECK_URL:-https://$domain}"
backup_dir="${BACKUP_DIR:-/var/backups/edutest}"
problems=0

echo "==> Containers"
for service in web api worker scheduler mysql redis; do
  state="$(docker compose ps --format '{{.State}}' "$service" 2>/dev/null)"
  printf '  %-10s %s\n' "$service" "${state:-missing}"
  [ "$state" = "running" ] || problems=$((problems + 1))
done

echo "==> HTTP ($url)"
for path in /healthz /up; do
  if curl -fsS -o /dev/null --max-time 10 "$url$path"; then
    echo "  $path ok"
  else
    echo "  $path FAILED"
    problems=$((problems + 1))
  fi
done

echo "==> Server"
disk_used="$(df --output=pcent / | tail -1 | tr -dc '0-9')"
echo "  disk used: ${disk_used}%"
[ "$disk_used" -lt 85 ] || { echo "  disk almost full"; problems=$((problems + 1)); }
free -m | awk '/^Mem:/ { printf "  memory: %d MB used of %d MB\n", $3, $2 }'
docker stats --no-stream --format '  {{.Name}}: {{.MemUsage}}' 2>/dev/null

echo "==> Backups ($backup_dir)"
latest="$(ls -1t "$backup_dir"/edutest-db-*.sql.gz 2>/dev/null | head -1)"
if [ -z "$latest" ]; then
  echo "  no backup yet (./backup.sh)"
elif [ -n "$(find "$latest" -mtime +1)" ]; then
  echo "  latest backup is older than 2 days: $latest"
  problems=$((problems + 1))
else
  echo "  latest: $(basename "$latest")"
fi

if [ "$problems" -eq 0 ]; then
  echo "All good."
else
  echo "$problems problem(s) found."
  exit 1
fi
