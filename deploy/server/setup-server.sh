#!/usr/bin/env bash
# Dựng máy chủ Ubuntu (24.04 LTS trở lên) cho Duyệt đề xuất. Chạy bằng root; chạy lại nhiều lần vẫn an toàn:
#   sudo bash setup-server.sh --domain duyet.congty.vn --email it@congty.vn      # VPS có tên miền
#   sudo bash setup-server.sh --domain 192.168.1.20 --tls selfsigned              # máy chủ nội bộ
# Chạy lại không đụng tới .env, mật khẩu database hay chứng chỉ đã có.
set -Eeuo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
APP_DIR=/var/www/key-sign
APP_USER=keysign        # user triển khai; cũng là role PostgreSQL chủ bảng (đăng nhập peer qua socket, không mật khẩu)
WEB_USER=www-data       # PHP-FPM, hàng đợi, lịch chạy
DB_NAME=keysign
DB_APP_ROLE=keysign_app # role app dùng khi chạy: đọc/ghi dữ liệu, không sửa/xóa được nhật ký duyệt

DOMAIN=""
EMAIL=""
TLS=letsencrypt

die() { echo "Lỗi: $*" >&2; exit 1; }
step() { printf '\n==> %s\n' "$*"; }
usage() { sed -n '2,5p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }

while [ $# -gt 0 ]; do
    case "$1" in
        --domain) DOMAIN=${2:-}; shift 2 ;;
        --email) EMAIL=${2:-}; shift 2 ;;
        --tls) TLS=${2:-}; shift 2 ;;
        -h|--help) usage ;;
        *) die "Không hiểu tham số: $1" ;;
    esac
done

[ "$(id -u)" -eq 0 ] || die "Cần chạy bằng root: sudo bash $0 ..."
[ -n "$DOMAIN" ] || usage
cd / # runuser giữ thư mục hiện tại; postgres không vào được /root
[[ $DOMAIN =~ ^[A-Za-z0-9.-]+$ ]] || die "Tên miền không hợp lệ: $DOMAIN"
case "$TLS" in letsencrypt|selfsigned) ;; *) die "--tls chỉ nhận letsencrypt hoặc selfsigned" ;; esac

IS_IP=false
[[ $DOMAIN =~ ^[0-9]+(\.[0-9]+){3}$ ]] && IS_IP=true
if [ "$TLS" = letsencrypt ]; then
    $IS_IP && die "Let's Encrypt không cấp chứng chỉ cho địa chỉ IP: dùng --tls selfsigned hoặc trỏ một tên miền về máy"
    [[ $EMAIL =~ ^[^[:space:]\'\"]+@[^[:space:]\'\"]+$ ]] || die "Let's Encrypt cần --email hợp lệ để báo khi chứng chỉ sắp hết hạn"
fi

# shellcheck source=/dev/null
. /etc/os-release
if [ "${ID:-}" != ubuntu ]; then
    echo "Cảnh báo: script viết cho Ubuntu, máy này là ${PRETTY_NAME:-không rõ}" >&2
fi

step "Cài gói hệ thống"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
# Gói php-* trỏ tới bản PHP mặc định của Ubuntu (24.04: 8.3); app cần PHP 8.3 trở lên
apt-get install -y -q \
    nginx postgresql \
    php-fpm php-cli php-pgsql php-intl php-mbstring php-xml php-zip php-gd php-bcmath php-curl \
    composer unzip acl curl openssl rsync certbot ufw fail2ban unattended-upgrades

PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
PHP_FPM=php${PHP_VERSION}-fpm
php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || die "Cần PHP 8.3 trở lên, máy có PHP $PHP_VERSION"

timedatectl set-timezone Asia/Ho_Chi_Minh

step "Tạo user $APP_USER (dùng để triển khai qua SSH)"
id "$APP_USER" >/dev/null 2>&1 || useradd --create-home --shell /bin/bash "$APP_USER"
home=$(getent passwd "$APP_USER" | cut -d: -f6)
install -d -m 700 -o "$APP_USER" -g "$APP_USER" "$home/.ssh"
# Cho phép đăng nhập keysign bằng đúng khóa SSH đang dùng để vào root/sudo
src_keys=/root/.ssh/authorized_keys
if [ -n "${SUDO_USER:-}" ] && [ "$SUDO_USER" != root ]; then
    src_keys="$(getent passwd "$SUDO_USER" | cut -d: -f6)/.ssh/authorized_keys"
fi
if [ ! -s "$home/.ssh/authorized_keys" ] && [ -s "$src_keys" ]; then
    install -m 600 -o "$APP_USER" -g "$APP_USER" "$src_keys" "$home/.ssh/authorized_keys"
fi
[ -s "$home/.ssh/authorized_keys" ] || echo "Cảnh báo: $APP_USER chưa có khóa SSH, thêm khóa vào $home/.ssh/authorized_keys" >&2

step "Tạo thư mục $APP_DIR"
# Code thuộc keysign, nhóm www-data chỉ đọc; setgid để file mới tạo cũng thuộc nhóm www-data
for dir in "$APP_DIR" "$APP_DIR/releases" "$APP_DIR/shared"; do
    install -d -m 2750 -o "$APP_USER" -g "$WEB_USER" "$dir"
done
# storage dùng chung giữa các bản phát hành: cả keysign (lúc triển khai) và www-data (lúc chạy) đều ghi được
for sub in "" app app/private app/public framework framework/cache framework/cache/data \
    framework/sessions framework/testing framework/views logs; do
    dir="$APP_DIR/shared/storage${sub:+/$sub}"
    install -d -m 2770 -o "$APP_USER" -g "$WEB_USER" "$dir"
    setfacl -m "u:$APP_USER:rwX,u:$WEB_USER:rwX" -m "d:u:$APP_USER:rwX,d:u:$WEB_USER:rwX" "$dir"
done
install -d -m 755 /var/www/letsencrypt

step "Tạo database $DB_NAME và 2 role PostgreSQL"
systemctl enable --now postgresql
psql_admin() { runuser -u postgres -- psql -X -q -v ON_ERROR_STOP=1 -d postgres; }
psql_admin <<SQL
SELECT 'CREATE ROLE $APP_USER LOGIN' WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$APP_USER')\gexec
SELECT 'CREATE ROLE $DB_APP_ROLE LOGIN' WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$DB_APP_ROLE')\gexec
SELECT 'CREATE DATABASE $DB_NAME OWNER $APP_USER TEMPLATE template0 ENCODING ''UTF8'' LOCALE ''C.UTF-8'' LOCALE_PROVIDER icu ICU_LOCALE ''vi-VN'''
    WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '$DB_NAME')\gexec
REVOKE ALL ON DATABASE $DB_NAME FROM PUBLIC;
GRANT CONNECT ON DATABASE $DB_NAME TO $DB_APP_ROLE;
SQL

ENV_FILE=$APP_DIR/shared/.env
if [ ! -f "$ENV_FILE" ]; then
    step "Tạo $ENV_FILE (APP_KEY và mật khẩu database ngẫu nhiên)"
    db_password=$(openssl rand -hex 24)
    app_key="base64:$(openssl rand -base64 32)"
    psql_admin <<SQL
ALTER ROLE $DB_APP_ROLE PASSWORD '$db_password';
SQL
    sed -e "s|__DOMAIN__|$DOMAIN|g" -e "s|__APP_KEY__|$app_key|g" -e "s|__DB_PASSWORD__|$db_password|g" \
        "$HERE/env.production" > "$ENV_FILE.tmp"
    install -m 640 -o "$APP_USER" -g "$WEB_USER" "$ENV_FILE.tmp" "$ENV_FILE"
    rm -f "$ENV_FILE.tmp"
    unset db_password app_key
else
    echo "$ENV_FILE đã có, giữ nguyên"
fi

step "Cấu hình PHP-FPM $PHP_VERSION"
install -m 644 "$HERE/php-key-sign.ini" "/etc/php/$PHP_VERSION/fpm/conf.d/99-key-sign.ini"
systemctl enable "$PHP_FPM"
systemctl restart "$PHP_FPM"

step "Cài lệnh key-sign-deploy, key-sign-backup và dịch vụ chạy nền"
install -m 755 "$HERE/deploy.sh" /usr/local/bin/key-sign-deploy
install -m 700 "$HERE/backup.sh" /usr/local/sbin/key-sign-backup
cat > /etc/key-sign.conf <<EOF
# Ghi bởi setup-server.sh; key-sign-deploy đọc file này
APP_USER=$APP_USER
DOMAIN=$DOMAIN
PHP_FPM=$PHP_FPM
EOF
chmod 644 /etc/key-sign.conf

[ -f /etc/default/key-sign-backup ] || cat > /etc/default/key-sign-backup <<'EOF'
# Cấu hình key-sign-backup (sao lưu lúc 1h30 mỗi đêm)
BACKUP_DIR=/var/backups/key-sign
BACKUP_KEEP_DAYS=14
# Chép thêm sang máy khác bằng rsync qua SSH (root cần khóa SSH tới máy đó), ví dụ:
# BACKUP_REMOTE=backup@nas.congty.local:/backups/key-sign
BACKUP_REMOTE=
EOF

# keysign chỉ được nạp lại PHP-FPM và khởi động lại hàng đợi, không có quyền root nào khác
cat > /etc/sudoers.d/key-sign <<EOF
$APP_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload $PHP_FPM, /usr/bin/systemctl restart key-sign-queue.service
EOF
chmod 440 /etc/sudoers.d/key-sign
visudo -cqf /etc/sudoers.d/key-sign || die "File sudoers sinh ra bị lỗi"

install -m 644 "$HERE"/systemd/key-sign-*.service "$HERE"/systemd/key-sign-*.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable key-sign-queue.service
systemctl enable --now key-sign-scheduler.timer key-sign-backup.timer
if [ -e "$APP_DIR/current" ]; then
    systemctl restart key-sign-queue.service
fi

step "Tường lửa: chỉ mở SSH, HTTP, HTTPS"
ssh_port=$(sshd -T 2>/dev/null | awk '$1 == "port" { print $2; exit }')
ufw allow "${ssh_port:-22}/tcp" >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw --force enable >/dev/null
systemctl enable --now fail2ban || echo "Cảnh báo: fail2ban không chạy được, bỏ qua" >&2
dpkg-reconfigure -f noninteractive unattended-upgrades

step "Nginx và HTTPS ($TLS)"
write_nginx() {
    sed -e "s|__DOMAIN__|$DOMAIN|g" -e "s|__CERT__|$1|g" -e "s|__KEY__|$2|g" \
        -e "s|__PHP_FPM_SOCK__|/run/php/$PHP_FPM.sock|g" \
        "$HERE/nginx-key-sign.conf" > /etc/nginx/sites-available/key-sign
    ln -sfn /etc/nginx/sites-available/key-sign /etc/nginx/sites-enabled/key-sign
    rm -f /etc/nginx/sites-enabled/default
    nginx -t
    systemctl enable nginx >/dev/null
    systemctl reload-or-restart nginx
}

# Luôn có sẵn chứng chỉ tự ký để Nginx chạy được, kể cả trước khi Let's Encrypt cấp chứng chỉ thật
cert_dir=/etc/ssl/key-sign
if [ ! -f "$cert_dir/fullchain.pem" ]; then
    install -d -m 755 "$cert_dir"
    if $IS_IP; then san="IP:$DOMAIN"; else san="DNS:$DOMAIN"; fi
    openssl req -x509 -newkey rsa:2048 -sha256 -days 825 -nodes -subj "/CN=$DOMAIN" \
        -addext "subjectAltName=$san" -keyout "$cert_dir/privkey.pem" -out "$cert_dir/fullchain.pem" 2>/dev/null
    chmod 600 "$cert_dir/privkey.pem"
fi

le_dir=/etc/letsencrypt/live/$DOMAIN
if [ "$TLS" = letsencrypt ] && [ -f "$le_dir/fullchain.pem" ]; then
    write_nginx "$le_dir/fullchain.pem" "$le_dir/privkey.pem"
else
    write_nginx "$cert_dir/fullchain.pem" "$cert_dir/privkey.pem"
fi

if [ "$TLS" = letsencrypt ] && [ ! -f "$le_dir/fullchain.pem" ]; then
    # Chạy lệnh này nghĩa là đồng ý điều khoản của Let's Encrypt (https://letsencrypt.org/repository/)
    certbot certonly --webroot -w /var/www/letsencrypt -d "$DOMAIN" \
        --email "$EMAIL" --agree-tos --no-eff-email --non-interactive \
        --deploy-hook "systemctl reload nginx"
    write_nginx "$le_dir/fullchain.pem" "$le_dir/privkey.pem"
fi

step "Xong"
cat <<EOF
Máy chủ đã sẵn sàng. Việc tiếp theo:
  1. Trên máy Windows, trong thư mục dự án, đẩy code lên:
       .\\deploy\\push.ps1 -Server $APP_USER@$DOMAIN
  2. Tạo tài khoản quản trị đầu tiên:
       ssh -t $APP_USER@$DOMAIN key-sign-deploy admin
  3. Điền SMTP trong $ENV_FILE (sudo -u $APP_USER nano $ENV_FILE)
     rồi chạy: sudo -u $APP_USER key-sign-deploy config
EOF
if [ "$TLS" = selfsigned ]; then
    echo "  Chứng chỉ tự ký: trình duyệt sẽ cảnh báo cho tới khi máy trạm tin chứng chỉ $cert_dir/fullchain.pem."
fi
