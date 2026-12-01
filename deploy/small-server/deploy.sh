#!/usr/bin/env bash
# Install or update EDU Test on this server. Safe to run again at any time:
#   ./deploy.sh            pull the latest code, rebuild, restart (migrations run automatically)
#   ./deploy.sh --no-pull  rebuild what is checked out
# The first run creates .env with random secrets and stops so you can fill in the
# domain, the first superadmin and the mail settings.
set -euo pipefail
cd "$(dirname "$0")"

if [ ! -f .env ]; then
  random() { openssl rand -hex 24; }
  cat > .env <<EOF
# --- Fill these in ---------------------------------------------------------
DOMAIN=test.example.uz
SUPERADMIN_NAME="Platform Superadmin"
SUPERADMIN_EMAIL=
SUPERADMIN_PASSWORD=$(openssl rand -base64 18)

# Password-reset emails (optional; without SMTP they only go to the log)
MAIL_MAILER=log
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="EDU Test"

# --- Generated, keep secret -------------------------------------------------
APP_NAME="EDU Test"
APP_KEY=base64:$(openssl rand -base64 32)
DB_PASSWORD=$(random)
DB_ROOT_PASSWORD=$(random)
REDIS_PASSWORD=$(random)
EOF
  chmod 600 .env
  echo "Created deploy/small-server/.env with generated secrets."
  echo "Edit DOMAIN and SUPERADMIN_EMAIL (nano .env), then run ./deploy.sh again."
  echo "The superadmin password is SUPERADMIN_PASSWORD in that file; change it after the first login."
  exit 0
fi

if grep -q '^DOMAIN=test.example.uz' .env || grep -q '^SUPERADMIN_EMAIL=$' .env; then
  echo "Set DOMAIN and SUPERADMIN_EMAIL in deploy/small-server/.env first." >&2
  exit 1
fi

if [ "${1:-}" != "--no-pull" ]; then
  echo "==> Pulling the latest code"
  git -C ../.. pull --ff-only
fi

echo "==> Building images"
docker compose build --pull

echo "==> Starting (database migrations run in the api container)"
docker compose up -d --remove-orphans --wait --wait-timeout 300

echo "==> Roles, plans and the superadmin from .env (idempotent)"
docker compose exec -T api php artisan db:seed --force

docker image prune -f > /dev/null

./check.sh
