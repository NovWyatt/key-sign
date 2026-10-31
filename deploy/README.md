# Triển khai lên máy chủ

Bộ triển khai cho **Ubuntu 24.04 LTS** (hoặc mới hơn), dùng được cho cả VPS thuê lẫn máy chủ nội bộ công ty. Mọi lệnh gửi đi từ máy Windows bằng `deploy\push.ps1`, không cần đăng nhập máy chủ làm tay.

| File | Việc |
|---|---|
| `push.ps1` | Chạy trên Windows: dựng máy chủ lần đầu (`-Setup`) hoặc đóng gói commit và triển khai |
| `server/setup-server.sh` | Cài PHP, PostgreSQL, Nginx, HTTPS, tường lửa, tạo user/role/database, dịch vụ chạy nền |
| `server/deploy.sh` | Cài thành lệnh `key-sign-deploy`: cài bản mới, tự quay lui, rollback, nạp lại `.env` |
| `server/backup.sh` | Cài thành lệnh `key-sign-backup`: sao lưu mỗi đêm |
| `server/nginx-key-sign.conf`, `server/php-key-sign.ini`, `server/systemd/*` | Mẫu cấu hình |
| `server/env.production` | Mẫu `.env` máy chủ |

## Cần chuẩn bị

- **Máy chủ Ubuntu sạch:** 2 vCPU, 2 GB RAM, 40 GB ổ là dư cho vài chục người dùng. Cần mở cổng 22, 80, 443 (VPS: mở cả ở tường lửa của nhà cung cấp) và ra được internet để cài gói.
- **SSH bằng khóa** vào root, hoặc vào một user có sudo, từ máy Windows.
- **Tên miền** trỏ về IP máy chủ để có HTTPS Let's Encrypt. Máy chủ nội bộ không có tên miền thì dùng chứng chỉ tự ký (`-Tls selfsigned`).
- **Tài khoản SMTP** để gửi email báo phiếu. Điền sau cũng được: chưa điền thì chỉ có thông báo chuông trong app.

## Bố trí trên máy chủ

```
/var/www/key-sign/
├── current -> releases/20261031-153000   bản đang chạy (Nginx trỏ vào current/public)
├── releases/                             5 bản gần nhất, để quay lui
└── shared/
    ├── .env                              cấu hình và bí mật (APP_KEY, mật khẩu database)
    └── storage/                          file báo giá, log (dùng chung cho mọi bản)
```

| Danh tính | Dùng để | Quyền |
|---|---|---|
| `keysign` (user Linux, cũng là role PostgreSQL chủ bảng) | SSH triển khai, chạy migration | Chủ các bảng. Vào database qua Unix socket, xác thực theo user Linux nên **không có mật khẩu nào để lộ** |
| `www-data` (Nginx, PHP-FPM, hàng đợi, lịch) | Chạy app | Đọc code, ghi `shared/storage` |
| `keysign_app` (role PostgreSQL) | App kết nối database | Đọc/ghi dữ liệu. **Không** sửa/xóa được nhật ký duyệt, không tắt được trigger, không tạo được bảng |

Nhờ tách role, kể cả khi app bị chiếm quyền (lộ `.env`), kẻ tấn công cũng không sửa lén được nhật ký duyệt: database từ chối ngay ở tầng quyền, trước cả trigger.

## 1. Dựng máy chủ (một lần)

Mở PowerShell trong thư mục dự án. Với VPS có tên miền:

```powershell
.\deploy\push.ps1 -Server root@203.0.113.10 -Setup -Domain duyet.congty.vn -Email it@congty.vn
```

Với máy chủ nội bộ chỉ có IP:

```powershell
.\deploy\push.ps1 -Server admin@192.168.1.20 -Setup -Domain 192.168.1.20 -Tls selfsigned
```

Script cài gói, đặt múi giờ Việt Nam, tạo user `keysign` (dùng chung khóa SSH bạn vừa đăng nhập), tạo database (sắp xếp tiếng Việt theo ICU) và 2 role, sinh `.env` với `APP_KEY` và mật khẩu database ngẫu nhiên. Sau đó nó bật tường lửa (chỉ mở SSH, 80, 443), fail2ban, cập nhật bảo mật tự động, Nginx với HTTPS, dịch vụ hàng đợi email, lịch chạy và sao lưu.

- Dùng Let's Encrypt nghĩa là bạn đồng ý [điều khoản của Let's Encrypt](https://letsencrypt.org/repository/). Chứng chỉ tự gia hạn.
- Chạy lại `-Setup` bất cứ lúc nào để cập nhật script và cấu hình (ví dụ sau khi sửa thư mục `deploy/server`). Script không đụng tới `.env`, mật khẩu database hay chứng chỉ đã có.

## 2. Triển khai

```powershell
.\deploy\push.ps1 -Server keysign@duyet.congty.vn
```

Script đóng gói **commit hiện tại** (thay đổi chưa commit không được gửi đi), rồi trên máy chủ chạy lần lượt:
1. Giải nén vào `releases/<thời điểm>`.
2. `composer install --no-dev`, cache cấu hình/route/view.
3. Migration bằng role chủ bảng, cấp lại quyền cho `keysign_app`, nạp ngưỡng duyệt nếu bảng còn trống.
4. Chuyển `current` sang bản mới, nạp lại PHP-FPM, khởi động lại hàng đợi.
5. Gọi `https://<tên miền>/up`: chỉ trả 200 khi app đọc được database. Không đạt thì **tự quay về bản cũ** và báo lỗi.

Bước 1–3 hỏng thì bản đang chạy giữ nguyên. Quay lui **không** lùi database, nên migration phải tương thích với code cũ: thêm cột/bảng thì được, xóa hay đổi tên cột thì tách làm 2 lần triển khai.

Lần đầu, tạo tài khoản quản trị (nhập mật khẩu ở dấu nhắc ẩn), rồi đăng nhập web và cài 2FA:

```powershell
ssh -t keysign@duyet.congty.vn key-sign-deploy admin
```

## 3. Điền email (SMTP)

```powershell
ssh -t keysign@duyet.congty.vn nano /var/www/key-sign/shared/.env
```

Sửa các dòng `MAIL_*`, đổi `MAIL_MAILER=smtp`, lưu lại rồi nạp lại:

```powershell
ssh keysign@duyet.congty.vn key-sign-deploy config
```

## Lệnh thường dùng

Chạy qua `ssh keysign@<máy chủ> <lệnh>`, hoặc `sudo -u keysign <lệnh>` khi đang ở trên máy chủ.

| Lệnh | Việc |
|---|---|
| `key-sign-deploy releases` | Liệt kê các bản đã cài (dấu `*` là bản đang chạy, kèm mã commit) |
| `key-sign-deploy rollback` | Quay về bản trước |
| `key-sign-deploy config` | Nạp lại `.env` sau khi sửa |
| `key-sign-deploy admin` | Tạo thêm tài khoản quản trị |
| `key-sign-deploy artisan approvals:verify` | Kiểm tra nhật ký duyệt ngay (tự chạy 2h sáng; phát hiện bị sửa thì báo chuông và email cho quản trị viên) |
| `key-sign-deploy artisan down` / `up` | Bật/tắt chế độ bảo trì |

Xem log và dịch vụ trên máy chủ:

```bash
tail -f /var/www/key-sign/shared/storage/logs/laravel-$(date +%F).log
```

```bash
journalctl -u key-sign-queue -n 50
```

```bash
systemctl list-timers 'key-sign*'
```

## Sao lưu

Mỗi đêm lúc 1h30, `key-sign-backup` tạo `/var/backups/key-sign/<thời điểm>/` gồm:
- `db.dump`: toàn bộ database (`pg_dump` dạng custom);
- `files.tar.gz`: file báo giá;
- `env`: bản sao `.env`. Thiếu `APP_KEY` trong đó thì không giải mã được khóa 2FA, mọi người phải cài lại;
- `SHA256SUMS`: để kiểm tra bản sao lưu còn nguyên.

Bản sao lưu được giữ 14 ngày. Chạy tay bằng `sudo key-sign-backup`; cấu hình ở `/etc/default/key-sign-backup`.

**Bản sao lưu nằm trên chính máy chủ thì chưa đủ.** Đặt `BACKUP_REMOTE` (rsync qua SSH tới NAS hoặc máy khác; root cần khóa SSH tới máy đó), hoặc định kỳ tải về bằng `scp`. Bản sao lưu chứa `.env` có mật khẩu, nên phải giữ kín và mã hóa nếu để trên dịch vụ đám mây.

## Khôi phục

Trên máy chủ, mở shell root (`sudo -i`):

```bash
cd /var/backups/key-sign/20261031-013000 && sha256sum -c SHA256SUMS
```

```bash
sudo -u keysign key-sign-deploy artisan down && systemctl stop key-sign-queue key-sign-scheduler.timer
```

```bash
runuser -u postgres -- pg_restore --clean --if-exists --no-owner --role=keysign --dbname=keysign < db.dump
```

```bash
tar --acls -C /var/www/key-sign/shared/storage/app -xzf files.tar.gz
```

```bash
sudo -u keysign key-sign-deploy artisan db:grant-runtime --database=pgsql_owner
```

```bash
systemctl start key-sign-scheduler.timer key-sign-queue && sudo -u keysign key-sign-deploy artisan approvals:verify
```

```bash
sudo -u keysign key-sign-deploy artisan up
```

**Sang máy chủ mới:**
1. Chạy `-Setup` trên máy mới.
2. Chép file `env` của bản sao lưu đè lên `/var/www/key-sign/shared/.env`. Giữ quyền bằng `install -m 640 -o keysign -g www-data env /var/www/key-sign/shared/.env`.
3. Đặt lại mật khẩu role cho khớp file đó:
   ```bash
   pw=$(grep '^DB_PASSWORD=' /var/www/key-sign/shared/.env | cut -d= -f2-) && runuser -u postgres -- psql -c "ALTER ROLE keysign_app PASSWORD '$pw'"
   ```
4. Triển khai một lần, rồi khôi phục như trên.

Nên diễn tập khôi phục một lần ngay sau khi cài, trên một máy thử.

## Kiểm tra sau khi cài

- [ ] Mở `https://<tên miền>` thấy trang đăng nhập, trình duyệt không cảnh báo chứng chỉ (Let's Encrypt).
- [ ] Đăng nhập quản trị, cài 2FA.
- [ ] Tạo dự án, tài khoản, và ít nhất một người duyệt cho mỗi cấp 1–4.
- [ ] Lập thử một phiếu, duyệt thử, email báo phiếu đến hộp thư.
- [ ] `sudo key-sign-backup` chạy được và bản sao lưu đã được chép ra ngoài máy chủ.
- [ ] `systemctl list-timers 'key-sign*'` có 2 timer: lịch chạy và sao lưu.

## Giới hạn

- Script đã qua kiểm tra cú pháp và ShellCheck. Phần database (tạo role, migration bằng role chủ bảng, cấp quyền, sao lưu/khôi phục) đã được diễn tập trên PostgreSQL. Nhưng toàn bộ script chưa chạy trên một máy Ubuntu thật, nên lần dựng đầu nên đọc kỹ output.
- Một máy chủ duy nhất, chưa có giám sát uptime từ bên ngoài. Có thể dùng một dịch vụ ping miễn phí gọi `/up`.
