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
4. **In phiếu:** nút **Xuất PDF** trên trang phiếu (phiếu đã nộp). Bản in A4 có số tiền bằng chữ, ý kiến từng cấp, hàng ô ký và mã QR.
   - Ai cầm bản in (ví dụ kế toán) quét QR là mở được trang kiểm tra, không cần tài khoản.
   - Trang cho biết bản in có khớp hệ thống không và có phải bản mới nhất không. Nó chỉ hiện đúng những gì đã in trên giấy.
   - Muốn in tên công ty ở đầu phiếu thì đặt `KEY_SIGN_ORGANIZATION` trong `.env`.
5. **Ủy quyền khi vắng:** người duyệt nghỉ phép hoặc đi công tác vào **Ủy quyền duyệt › Ủy quyền ký thay**, chọn người ký thay và khoảng ngày (tối đa 90 ngày).
   - Trong những ngày đó, người ký thay thấy các phiếu đang chờ người vắng trong tab **Chờ tôi duyệt** và được báo khi có phiếu mới. Họ duyệt ở mọi cấp, mọi dự án người vắng phụ trách.
   - Người ký thay dùng mã xác thực của chính họ. Nhật ký, bản PDF và trang kiểm tra ghi "X (thay mặt Y)".
   - Người vắng vẫn tự duyệt được, ai duyệt trước thì tính. Về sớm thì bấm **Thu hồi**; người ký thay cũng bấm Thu hồi được để từ chối nhận.
   - Ủy quyền không chuyển tiếp: người ký thay không ủy quyền lại phần quyền nhận được. Quy tắc tách quyền tính theo cả người bấm lẫn người được ký thay: quyền của một người chỉ dùng được một lần trong mỗi lượt duyệt.
   - Quản trị viên tạo hộ được cho người vắng.
6. **Báo cáo chi tiêu:** menu **Báo cáo chi tiêu** cho biết tiền đã duyệt theo dự án và tháng (tính theo ngày duyệt xong, giờ Việt Nam), theo loại đề xuất, số phiếu đang chờ và bị từ chối.
   - Lọc theo năm và dự án. Mỗi người chỉ thấy số của những phiếu mình được xem.
   - **Xuất Excel** tạo file 3 trang tính: theo dự án, theo loại, và danh sách từng phiếu (mã, ngày duyệt, số tiền) để kế toán đối chiếu.
   - Bảng điều khiển có thẻ số liệu: số phiếu chờ bạn duyệt, phiếu của bạn đang chờ, tiền đã duyệt tháng này, ủy quyền đang có hiệu lực.

**Quản trị viên** quản lý dự án (ai được lập phiếu), tài khoản, người duyệt từng cấp và ngưỡng duyệt.
- Người duyệt để trống dự án là **dùng chung toàn công ty**.
- Nếu một dự án có người duyệt riêng ở một cấp, cấp đó chỉ dùng người riêng.
- Một cấp có thể giao cho nhiều người; ai duyệt trước thì tính.

## An toàn

- **2FA bắt buộc:** mọi tài khoản phải cài ứng dụng xác thực (Google/Microsoft Authenticator) ngay lần đăng nhập đầu.
- **Ký duyệt bằng mã mới:** mã đã dùng không dùng lại được.
- **Tách quyền:** người lập không tự duyệt, kể cả qua người ký thay; một người không duyệt hai cấp của cùng một phiếu, dù tự ký hay ký thay.
- **Khóa sau khi nộp:** nội dung và file báo giá bị khóa khi phiếu đã nộp.
- **Nhật ký chỉ ghi thêm:** database chặn sửa/xóa. Trên máy chủ, app chạy bằng một role PostgreSQL không có quyền sửa/xóa nhật ký và không tắt được trigger. Mỗi dòng lưu nội dung phiếu và SHA-256 từng file lúc ký, nối chuỗi băm với dòng trước. `php artisan approvals:verify` (tự chạy 2h sáng) phát hiện mọi chỉnh sửa.
- **Bản in kiểm tra được:** QR mang mã băm của dòng nhật ký lúc in. Sửa số tiền hay tên người ký trên giấy thì không khớp trang kiểm tra; phiếu đã có thay đổi sau lúc in thì trang báo bản in đã cũ.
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

Mở http://127.0.0.1:8000. `DemoSeeder` tạo 3 chung cư, 8 tài khoản `…@demo.test` (mật khẩu chung là `DEMO_PASSWORD` trong `.env`), 6 phiếu ở đủ trạng thái, 8 phiếu đã kết thúc ở 4 tháng trước (cho báo cáo) và một ủy quyền: Vũ Thị Hà nghỉ phép 7 ngày, Phạm Thu Dung ký thay cấp 3. Database demo tạo trước khi có phần này thì chạy thêm `php artisan db:seed --class=DemoExtrasSeeder`.

| Tài khoản | Vai trò |
|---|---|
| `quantri@demo.test` | Quản trị viên |
| `an@demo.test` | Lập phiếu (Sunrise Tower, Lotus Residence) |
| `binh@demo.test` | Lập phiếu (Green Park, Lotus Residence) |
| `cuong@demo.test` | Duyệt cấp 1 riêng của Sunrise Tower |
| `dung@demo.test` | Duyệt cấp 1 (chung); 7 ngày sau khi seed thì ký thay cấp 3 cho Hà |
| `duc@demo.test` | Duyệt cấp 2 |
| `ha@demo.test` | Duyệt cấp 3 (đang nghỉ phép, ủy quyền cho Dung) |
| `hung@demo.test` | Duyệt cấp 4 |

Kiểm thử (cần database `key_sign_test`, xem `phpunit.xml`; test tách quyền database cần thêm role `key_sign_runtime_test`, cách tạo ghi trong `tests/Feature/DeploymentTest.php`, thiếu thì test đó tự bỏ qua):

```bash
php artisan test
```

## Triển khai lên máy chủ

Bộ triển khai cho Ubuntu 24.04 LTS (VPS hoặc máy chủ nội bộ) nằm trong `deploy/`; hướng dẫn đầy đủ ở [deploy/README.md](deploy/README.md). Tóm tắt, chạy từ PowerShell trong thư mục dự án:

1. Dựng máy chủ một lần (HTTPS, database, tường lửa, sao lưu mỗi đêm):
   ```powershell
   .\deploy\push.ps1 -Server root@<IP máy chủ> -Setup -Domain <tên miền> -Email <email quản trị>
   ```
2. Mỗi lần có bản mới (chỉ gửi code đã commit; bản mới không chạy được thì tự quay về bản cũ):
   ```powershell
   .\deploy\push.ps1 -Server keysign@<tên miền>
   ```
3. Lần đầu, tạo tài khoản quản trị:
   ```powershell
   ssh -t keysign@<tên miền> key-sign-deploy admin
   ```

**Sao lưu `APP_KEY`** (có trong bản sao lưu mỗi đêm): khóa bí mật 2FA được mã hóa bằng nó; mất `APP_KEY` thì mọi người phải cài lại 2FA.
