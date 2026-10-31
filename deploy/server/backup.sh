#!/usr/bin/env bash
# key-sign-backup: sao lưu database, file báo giá và .env (chứa APP_KEY) của Duyệt đề xuất.
# systemd chạy lúc 1h30 mỗi đêm (key-sign-backup.timer); chạy tay: sudo key-sign-backup
# Cấu hình ở /etc/default/key-sign-backup.
set -Eeuo pipefail
umask 077

[ "$(id -u)" -eq 0 ] || { echo "Cần chạy bằng root: sudo key-sign-backup" >&2; exit 1; }

# shellcheck source=/dev/null
if [ -f /etc/default/key-sign-backup ]; then . /etc/default/key-sign-backup; fi
APP_DIR=/var/www/key-sign
DB_NAME=keysign
BACKUP_DIR=${BACKUP_DIR:-/var/backups/key-sign}
BACKUP_KEEP_DAYS=${BACKUP_KEEP_DAYS:-14}
BACKUP_REMOTE=${BACKUP_REMOTE:-}

cd / # runuser giữ thư mục hiện tại; postgres không vào được /root
dest="$BACKUP_DIR/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$dest"
trap 'echo "Sao lưu thất bại, xóa bản dở dang $dest" >&2; rm -rf "$dest"' ERR

# Database: định dạng custom, khôi phục bằng pg_restore (xem deploy/README.md)
runuser -u postgres -- pg_dump --format=custom --dbname="$DB_NAME" > "$dest/db.dump"

# File báo giá (giữ chủ sở hữu và ACL); bỏ file tạm của Livewire (upload dở)
tar --acls -C "$APP_DIR/shared/storage/app" --exclude='private/livewire-tmp' -czf "$dest/files.tar.gz" private

# .env: thiếu APP_KEY thì không giải mã được khóa 2FA, mọi người phải cài lại
cp "$APP_DIR/shared/.env" "$dest/env"

(cd "$dest" && sha256sum db.dump files.tar.gz env > SHA256SUMS)
trap - ERR

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' -mtime +"$BACKUP_KEEP_DAYS" -exec rm -rf {} +

if [ -n "$BACKUP_REMOTE" ]; then
    rsync -a --delete "$BACKUP_DIR/" "$BACKUP_REMOTE/"
fi

echo "Đã sao lưu vào $dest ($(du -sh "$dest" | cut -f1))"
