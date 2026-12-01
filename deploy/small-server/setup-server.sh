#!/usr/bin/env bash
# One-time preparation of a fresh Ubuntu 22.04/24.04 VPS. Run as root:
#   curl -fsSL https://raw.githubusercontent.com/<owner>/<repo>/main/deploy/small-server/setup-server.sh | bash
# or copy the file to the server and run: sudo bash setup-server.sh
#
# Installs Docker, opens only SSH/HTTP/HTTPS, adds swap (MySQL + builds on 2 GB
# RAM), enables automatic security updates and a 03:30 daily backup cron entry
# once the app is cloned to /opt/edutest.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Run as root (sudo bash setup-server.sh)." >&2
  exit 1
fi

export DEBIAN_FRONTEND=noninteractive

echo "==> System packages and automatic security updates"
apt-get update -q
apt-get upgrade -yq
apt-get install -yq ca-certificates curl git ufw unattended-upgrades
dpkg-reconfigure -f noninteractive unattended-upgrades

echo "==> Docker"
if ! command -v docker > /dev/null; then
  curl -fsSL https://get.docker.com | sh
fi
systemctl enable --now docker

echo "==> Firewall: SSH, HTTP, HTTPS only"
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw allow 443/udp
ufw --force enable

echo "==> Swap (2 GB) if the server has none"
if ! swapon --show | grep -q .; then
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
  sysctl -w vm.swappiness=10
  echo 'vm.swappiness=10' > /etc/sysctl.d/99-edutest.conf
fi

echo "==> Daily backup at 03:30 (runs once /opt/edutest exists)"
cat > /etc/cron.d/edutest-backup <<'CRON'
30 3 * * * root [ -x /opt/edutest/deploy/small-server/backup.sh ] && /opt/edutest/deploy/small-server/backup.sh >> /var/log/edutest-backup.log 2>&1
CRON

echo "==> Read-only backup download account"
bash "$(dirname "$0")/setup-backup-access.sh" 2> /dev/null || echo "  (run setup-backup-access.sh from the cloned repository later)"

echo
echo "Done. Next:"
echo "  git clone <repository-url> /opt/edutest"
echo "  cd /opt/edutest/deploy/small-server && ./deploy.sh"
