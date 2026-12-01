#!/usr/bin/env bash
# Read-only SFTP access to the backups for your own computer (run as root):
#   bash setup-backup-access.sh                      # create the account (setup-server.sh does this)
#   bash setup-backup-access.sh "ssh-ed25519 AAAA..." # allow a computer's key (printed by edutest-backup.ps1 -Install)
#
# The account "edutest-backup" can only download from /var/backups/edutest: no
# shell, no writes, no access to the rest of the server, key login only.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Run as root." >&2
  exit 1
fi

account=edutest-backup
backup_dir=/var/backups/edutest

getent group "$account" > /dev/null || groupadd --system "$account"
id "$account" > /dev/null 2>&1 || useradd --system --gid "$account" --create-home --shell /usr/sbin/nologin "$account"

mkdir -p "$backup_dir"
chown root:"$account" "$backup_dir"
chmod 750 "$backup_dir"
find "$backup_dir" -maxdepth 1 -type f -name 'edutest-*' -exec chgrp "$account" {} + -exec chmod 640 {} +

cat > /etc/ssh/sshd_config.d/edutest-backup.conf <<EOF
Match User $account
    ChrootDirectory $backup_dir
    ForceCommand internal-sftp -R
    PasswordAuthentication no
    AllowTcpForwarding no
    AllowAgentForwarding no
    X11Forwarding no
    PermitTTY no
Match all
EOF
sshd -t
systemctl reload ssh 2> /dev/null || systemctl reload sshd

if [ -n "${1:-}" ]; then
  case "$1" in
    ssh-ed25519\ *|ssh-rsa\ *|ecdsa-sha2-*) ;;
    *) echo "That does not look like an SSH public key." >&2; exit 1 ;;
  esac
  home="$(getent passwd "$account" | cut -d: -f6)"
  install -d -m 700 -o "$account" -g "$account" "$home/.ssh"
  touch "$home/.ssh/authorized_keys"
  grep -qxF "$1" "$home/.ssh/authorized_keys" || echo "$1" >> "$home/.ssh/authorized_keys"
  chown "$account:$account" "$home/.ssh/authorized_keys"
  chmod 600 "$home/.ssh/authorized_keys"
  echo "Key added. The computer can now download backups as $account."
else
  echo "Account $account is ready. Add a computer with: bash setup-backup-access.sh \"<public key>\""
fi
