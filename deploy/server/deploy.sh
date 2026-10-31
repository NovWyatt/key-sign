#!/usr/bin/env bash
# key-sign-deploy: quản lý bản phát hành của Duyệt đề xuất trên máy chủ, chạy bằng user keysign.
#   key-sign-deploy <file.tar.gz> [mã commit]   cài bản mới (push.ps1 gọi lệnh này)
#   key-sign-deploy rollback                    quay về bản trước (database giữ nguyên)
#   key-sign-deploy releases                    liệt kê các bản đã cài
#   key-sign-deploy config                      nạp lại .env sau khi sửa
#   key-sign-deploy admin                       tạo tài khoản quản trị
#   key-sign-deploy artisan <lệnh...>           chạy lệnh artisan trên bản đang chạy
set -Eeuo pipefail
umask 027

APP_DIR=/var/www/key-sign
KEEP_RELEASES=5
# shellcheck source=/dev/null
. /etc/key-sign.conf # APP_USER, DOMAIN, PHP_FPM

die() { echo "Lỗi: $*" >&2; exit 1; }
step() { printf '==> %s\n' "$*"; }

[ "$(id -un)" = "$APP_USER" ] || die "Chạy bằng user $APP_USER: sudo -u $APP_USER key-sign-deploy $*"

current_release() { readlink -f "$APP_DIR/current" 2>/dev/null || true; }

all_releases() { find "$APP_DIR/releases" -mindepth 1 -maxdepth 1 -type d | sort; }

# Đổi symlink current trong một thao tác (rename), request đang chạy không thấy trạng thái dở dang
switch_to() {
    ln -sfn "$1" "$APP_DIR/current.tmp"
    mv -Tf "$APP_DIR/current.tmp" "$APP_DIR/current"
}

restart_services() {
    sudo -n /usr/bin/systemctl reload "$PHP_FPM"
    sudo -n /usr/bin/systemctl restart key-sign-queue.service
}

# /up chỉ trả 200 khi PHP-FPM chạy được app và đọc được database bằng role của app
healthy() {
    local _
    for _ in 1 2 3 4 5; do
        if curl -fsSk --max-time 10 --resolve "$DOMAIN:443:127.0.0.1" -o /dev/null "https://$DOMAIN/up"; then
            return 0
        fi
        sleep 2
    done
    return 1
}

lock() {
    exec 9>"$APP_DIR/.deploy.lock"
    flock -n 9 || die "Đang có một lần triển khai khác chạy"
}

deploy() {
    local archive=$1 revision=${2:-không rõ} release previous
    [ -f "$archive" ] || die "Không thấy file $archive"
    lock

    release="$APP_DIR/releases/$(date +%Y%m%d-%H%M%S)"
    previous=$(current_release)

    step "Giải nén bản $revision vào $release"
    mkdir "$release"
    trap 'echo "Triển khai thất bại, bản đang chạy vẫn giữ nguyên." >&2; rm -rf "$release"' ERR
    tar -xzf "$archive" -C "$release"
    echo "$revision" > "$release/REVISION"
    ln -s "$APP_DIR/shared/.env" "$release/.env"
    rm -rf "$release/storage"
    ln -s "$APP_DIR/shared/storage" "$release/storage"

    step "Cài thư viện PHP"
    composer install --working-dir="$release" --no-dev --optimize-autoloader --no-interaction --no-progress

    step "Tạo cache cấu hình, route, view"
    php "$release/artisan" optimize
    php "$release/artisan" filament:optimize

    # Migration chạy bằng role chủ bảng; sau đó cấp lại quyền cho role của app (bảng mới, nhật ký chỉ thêm)
    step "Cập nhật database"
    php "$release/artisan" migrate --force --database=pgsql_owner
    php "$release/artisan" db:grant-runtime --database=pgsql_owner
    php "$release/artisan" db:seed --force

    step "Chuyển sang bản mới"
    switch_to "$release"
    trap - ERR
    restart_services

    if ! healthy; then
        echo "Bản mới không trả lời /up." >&2
        if [ -n "$previous" ]; then
            switch_to "$previous"
            restart_services
            echo "Đã quay về bản $(basename "$previous")." >&2
        fi
        echo "Xem log: $APP_DIR/shared/storage/logs/ và /var/log/nginx/key-sign.error.log" >&2
        exit 1
    fi

    prune
    step "Xong: bản $(basename "$release") ($revision) đang chạy tại https://$DOMAIN"
}

# Giữ lại KEEP_RELEASES bản mới nhất để còn quay lui được
prune() {
    local current dir
    current=$(current_release)
    all_releases | head -n -"$KEEP_RELEASES" | while read -r dir; do
        [ "$dir" = "$current" ] || rm -rf "$dir"
    done
}

rollback() {
    local current target
    lock
    current=$(current_release)
    [ -n "$current" ] || die "Chưa có bản nào đang chạy"
    target=$(all_releases | awk -v cur="$current" '$0 == cur { print prev; exit } { prev = $0 }')
    [ -n "$target" ] || die "Không còn bản nào cũ hơn $(basename "$current")"

    step "Quay về bản $(basename "$target")"
    php "$target/artisan" optimize # .env có thể đã đổi kể từ lúc cài bản này
    switch_to "$target"
    restart_services
    healthy || die "Bản $(basename "$target") cũng không trả lời /up"
    step "Xong. Database không quay lui: migration của bản mới hơn vẫn còn."
}

list_releases() {
    local current dir mark
    current=$(current_release)
    while read -r dir; do
        mark="  "
        [ "$dir" = "$current" ] && mark="* "
        echo "$mark$(basename "$dir")  $(cat "$dir/REVISION" 2>/dev/null || true)"
    done < <(all_releases)
}

reload_config() {
    local current
    lock
    current=$(current_release)
    [ -n "$current" ] || die "Chưa có bản nào đang chạy"
    php "$current/artisan" optimize
    restart_services
    healthy || die "App không trả lời /up sau khi nạp lại .env, kiểm tra lại giá trị vừa sửa"
    step "Đã nạp lại .env"
}

in_current() {
    local current
    current=$(current_release)
    [ -n "$current" ] || die "Chưa có bản nào đang chạy"
    cd "$current"
    php artisan "$@"
}

case "${1:-}" in
    rollback) rollback ;;
    releases) list_releases ;;
    config) reload_config ;;
    admin) in_current app:create-admin ;;
    artisan) shift; in_current "$@" ;;
    "" | -h | --help) sed -n '2,8p' "$0" | sed 's/^# \{0,1\}//' ;;
    *) deploy "$@" ;;
esac
