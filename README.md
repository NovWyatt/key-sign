# Duyệt đề xuất

App web nội bộ để các dự án chung cư lập **đề xuất mua sắm / sửa chữa**, kèm file báo giá, và được **duyệt tuần tự theo số tiền** thay cho phiếu giấy.

| Số tiền | Cần duyệt |
|---|---|
| đến 3.000.000 ₫ | Cấp 1 |
| trên 3 triệu đến 5.000.000 ₫ | Cấp 1 → 2 |
| trên 5 triệu đến 10.000.000 ₫ | Cấp 1 → 2 → 3 |
| trên 10 triệu | Cấp 1 → 2 → 3 → 4 |

Ngưỡng nằm trong màn hình **Quản trị › Ngưỡng duyệt**, sửa được mà không cần lập trình. Phiếu đang chờ duyệt giữ nguyên chuỗi cấp đã tính lúc nộp.

## Cách dùng

1. **Người lập (thuộc dự án):** *Đề xuất › Lập đề xuất*: chọn dự án, ghi mua/sửa gì, số tiền, mô tả, đính kèm báo giá (PDF, JPG, PNG, XLSX, DOCX; tối đa 10 MB). Lưu nháp, kiểm tra, rồi bấm **Nộp phiếu**.
2. **Người duyệt:** tab **Chờ tôi duyệt** (menu có số đếm, chuông và email báo). Mở phiếu, xem báo giá, rồi bấm:
   - **Duyệt:** nhập mã 6 số mới trong ứng dụng xác thực để ký.
   - **Trả về sửa** hoặc **Từ chối:** bắt buộc ghi lý do.
3. Người lập luôn thấy phiếu đang ở cấp nào, ai đã duyệt, lúc nào, ý kiến gì. Phiếu bị trả về thì sửa rồi nộp lại, duyệt lại từ cấp 1.

**Quản trị viên** quản lý dự án (ai được lập phiếu), tài khoản, người duyệt từng cấp và ngưỡng duyệt.
- Người duyệt để trống dự án là **dùng chung toàn công ty**.
- Nếu một dự án có người duyệt riêng ở một cấp, cấp đó chỉ dùng người riêng.
- Một cấp có thể giao cho nhiều người; ai duyệt trước thì tính.

## An toàn

- **2FA bắt buộc:** mọi tài khoản phải cài ứng dụng xác thực (Google/Microsoft Authenticator) ngay lần đăng nhập đầu.
- **Ký duyệt bằng mã mới:** mã đã dùng không dùng lại được.
- **Tách quyền:** người lập không tự duyệt; một người không duyệt hai cấp của cùng một phiếu.
- **Khóa sau khi nộp:** nội dung và file báo giá bị khóa khi phiếu đã nộp.
- **Nhật ký chỉ ghi thêm:** database chặn sửa/xóa. Mỗi dòng lưu nội dung phiếu và SHA-256 từng file lúc ký, nối chuỗi băm với dòng trước. `php artisan approvals:verify` (tự chạy 2h sáng) phát hiện mọi chỉnh sửa.
- **File báo giá:** nằm ngoài thư mục web, chỉ người được xem phiếu mới tải được, kiểm tra loại file theo nội dung thật.
- **Không gọi CDN hay dịch vụ ngoài:** có header bảo mật (CSP, chống nhúng iframe, nosniff).

## Chạy thử trên máy (Windows + Larabox)

```bash
php artisan migrate --seed
```

```bash
php artisan db:seed --class=DemoSeeder
```

```bash
php artisan serve
```

Mở http://127.0.0.1:8000. `DemoSeeder` tạo 3 chung cư, 6 phiếu ở đủ trạng thái và 8 tài khoản `…@demo.test`; mật khẩu chung là `DEMO_PASSWORD` trong `.env`.

| Tài khoản | Vai trò |
|---|---|
| `quantri@demo.test` | Quản trị viên |
| `an@demo.test` | Lập phiếu (Sunrise Tower, Lotus Residence) |
| `binh@demo.test` | Lập phiếu (Green Park, Lotus Residence) |
| `cuong@demo.test` | Duyệt cấp 1 riêng của Sunrise Tower |
| `dung@demo.test` | Duyệt cấp 1 (chung) |
| `duc@demo.test` | Duyệt cấp 2 |
| `ha@demo.test` | Duyệt cấp 3 |
| `hung@demo.test` | Duyệt cấp 4 |

Kiểm thử (cần database `key_sign_test`, xem `phpunit.xml`):

```bash
php artisan test
```

## Triển khai lên máy chủ

1. Máy chủ Linux với:
   - PHP 8.3 (extension `pdo_pgsql`, `intl`, `mbstring`, `gd`, `zip`, `bcmath`, `fileinfo`);
   - PostgreSQL 16 trở lên;
   - Nginx hoặc Caddy có **HTTPS**.
2. Cài gói:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Tạo `.env` từ `.env.example`:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`;
   - `DB_*`;
   - `MAIL_*` (SMTP thật);
   - để trống `DEMO_PASSWORD`.
4. Tạo khóa ứng dụng:
   ```bash
   php artisan key:generate
   ```
   **Sao lưu `APP_KEY`:** khóa bí mật 2FA được mã hóa bằng nó; mất `APP_KEY` thì mọi người phải cài lại 2FA.
5. Tạo bảng, nạp ngưỡng duyệt và tạo admin đầu tiên:
   ```bash
   php artisan migrate --force && php artisan db:seed --force
   ```
   ```bash
   php artisan app:create-admin
   ```
6. Tối ưu:
   ```bash
   php artisan optimize && php artisan filament:optimize
   ```
7. Chạy nền bằng systemd:
   - `php artisan queue:work --tries=3` để gửi email;
   - cron `* * * * * php artisan schedule:run` để kiểm tra nhật ký hằng đêm.
8. Sao lưu hằng ngày: `pg_dump`, thư mục `storage/app/private` (file báo giá) và `.env`.
9. Tách 2 role PostgreSQL: role chủ bảng chỉ dùng để chạy migration; app kết nối bằng role chỉ có quyền đọc/ghi dữ liệu. Khi đó, kể cả khi app bị chiếm quyền, cũng không tắt được trigger bảo vệ nhật ký.
