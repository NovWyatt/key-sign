# Duyệt đề xuất (key-sign)

App web nội bộ của tổng công ty quản lý các dự án chung cư: dự án lập đề xuất mua/sửa (nội dung, số tiền, **bắt buộc kèm file báo giá**), phiếu được duyệt tuần tự 1–4 cấp theo số tiền. Hướng dẫn cho người dùng nằm trong `README.md`, triển khai máy chủ trong `deploy/README.md`.

## Stack

Laravel 13 (PHP 8.3) · Filament 5 (Livewire) · PostgreSQL 18 · PHPUnit 12. Hàng đợi, cache, session dùng driver database (không Redis). Giao diện tiếng Việt, giờ hiển thị `Asia/Ho_Chi_Minh`, database lưu UTC. Panel Filament phục vụ ngay tại `/`.

## Chạy trên máy Wyatt (Windows + Larabox)

- PostgreSQL của Larabox phải đang chạy (cổng 5432). Cách chắc nhất là bật bằng Larabox. Có thể tự chạy:
  `C:\Users\Wyatt\Larabox\bin\postgresql\postgresql-18.3.2\bin\pg_ctl.exe start -D C:\Users\Wyatt\Larabox\data\postgresql\data-18.3.2 -l C:\Users\Wyatt\Larabox\logs\postgresql.log`
  nhưng nếu bật từ shell của Claude thì nó chết theo shell đó (đã xảy ra 2026-10-31; dữ liệu vẫn nguyên nhờ crash recovery).
- Database `key_sign` (dev) và `key_sign_test` (test, `phpunit.xml` trỏ tới), role `key_sign`; mật khẩu trong `.env`.
- `php artisan migrate --seed` · `php artisan db:seed --class=DemoSeeder` (8 tài khoản `…@demo.test`, mật khẩu `DEMO_PASSWORD` trong `.env`; tự gọi `DemoExtrasSeeder`: phiếu 4 tháng trước + ủy quyền Hà → Dung) · `php artisan serve` · `php artisan test` · `php vendor/bin/pint`
- `.claude/launch.json` có cấu hình `key-sign` để mở bằng trình duyệt tích hợp.
- `php` chỉ có trong PATH của PowerShell/cmd (shim Larabox), Bash không thấy.
- Cache Composer đặt ở `D:\Repo\.cache` (ổ C chỉ dành cho Windows): `$env:COMPOSER_CACHE_DIR='D:\Repo\.cache\composer'`.
- `DeploymentTest` cần role `key_sign_runtime_test` (NOLOGIN, `key_sign` được `SET ROLE` sang); đã tạo trên máy Wyatt, thiếu thì 2 test tách quyền tự bỏ qua. Superuser `postgres` của Larabox vào được không cần mật khẩu.
- Rà script bash trong `deploy/server` bằng ShellCheck: `D:\Repo\.cache\shellcheck\shellcheck.exe --shell=bash deploy\server\*.sh` (cài 2026-10-31; `D:\Program Files` cần quyền quản trị nên để ở đây).
- `deploy/push.ps1` phải giữ BOM UTF-8: Windows PowerShell 5.1 đọc sai tiếng Việt trong file `.ps1` không có BOM.

## Kiến trúc

- `app/Services/ProposalWorkflow.php`: **mọi** chuyển trạng thái phiếu (nộp, duyệt, từ chối, trả về, hủy, xóa nháp). Mỗi thao tác là một transaction, khóa dòng phiếu (`lockForUpdate`), chụp chuỗi cấp lúc nộp, cấp mã `DX-năm-số` bằng upsert nguyên tử vào `proposal_counters`.
- `app/Services/ApprovalLog.php`: ghi và kiểm tra nhật ký băm (snapshot jsonb + SHA-256 chuẩn hóa khóa + chuỗi `prev_hash`).
- `app/Services/AttachmentStorage.php`: nhận file đã lưu tạm, kiểm tra đuôi khớp MIME đọc từ nội dung, băm, chuyển vào `proposals/{id}/`.
- `app/Services/SignatureConfirmation.php`: ký duyệt bằng mã TOTP mới (dùng `AppAuthentication::verifyCode` của Filament, chặn dùng lại mã).
- `app/Services/ProposalNotifier.php`: chuông Filament (ngay) và email (qua hàng đợi), bọc `rescue()` nên lỗi gửi không làm hỏng việc duyệt.
- `Proposal::scopeVisibleTo()` và `scopeAwaitingDecisionBy()` là nguồn sự thật cho "ai thấy" và "ai duyệt"; `ProposalPolicy` và `ProposalResource::getEloquentQuery()` dùng lại chúng.
- Màn hình: `app/Filament/Resources/*`; màn hình quản trị dùng trait `AdminOnly`. Trang chi tiết phiếu (`ViewProposal`) chứa các nút thao tác; view tiến trình và nhật ký ở `resources/views/filament/proposals/`.
- Triển khai (`deploy/`): Ubuntu, bản phát hành kiểu `releases/` + symlink `current`, `shared/.env` và `shared/storage` dùng chung. Hai role PostgreSQL:
  - `keysign` chủ bảng, chỉ chạy migration qua kết nối `pgsql_owner` (Unix socket, xác thực peer, không mật khẩu);
  - `keysign_app` là role app dùng khi chạy; `php artisan db:grant-runtime` (`GrantRuntimeAccess`) cấp quyền cho nó sau mỗi lần migrate.
  `/up` đọc database (listener `DiagnosingHealth` trong `AppServiceProvider`); `key-sign-deploy` dựa vào đó để tự quay lui. `approvals:verify` thấy nhật ký bị sửa thì báo chuông và email cho quản trị viên đang hoạt động.
- Bản in PDF (`app/Services/ProposalPdf.php`, view `resources/views/pdf/proposal.blade.php`, route `filament.admin.proposals.pdf`):
  - dompdf (thuần PHP, font DejaVu có đủ dấu); QR bằng chillerlan/php-qrcode, xuất PNG nên cần extension `gd`.
  - Nội dung lấy từ snapshot của dòng nhật ký mới nhất (`App\Support\ProposalDocument::asOf`), không lấy từ bảng `proposals`.
  - QR trỏ tới `/kiem-tra/{hash}` (`VerifyPrintController`): trang công khai, giới hạn số lần gọi; dựng lại đúng nội dung đó từ mã băm và cho biết bản in khớp, đã cũ, hay nhật ký bị sửa.
  - Số tiền bằng chữ: `Money::words()` đọc "lẻ" (105 → một trăm lẻ năm), "nghìn", "mốt/tư/lăm".
- Ủy quyền duyệt khi vắng (`approval_delegations`, `App\Services\ApprovalDelegations` tạo/thu hồi, màn hình `ApprovalDelegationResource`):
  - Ngày tính theo lịch Việt Nam (`ApprovalDelegation::today()`), cả hai đầu; không sửa/xóa, chỉ thu hồi.
  - `ApprovalDelegation::delegatorIdsFor($user)` (truy vấn con, một bước, không bắc cầu) được ghép vào `scopeAwaitingDecisionBy`/`scopeVisibleTo`.
  - `Proposal::authorityFor($actor)` chọn ký bằng quyền của ai (mình trước, rồi người ủy quyền); `signersThisRound()` gom cả người bấm lẫn người được ký thay để áp `KEY_SIGN_DISTINCT_APPROVERS`.
  - Ký thay thì `ApprovalLog::record(..., $onBehalfOf)` thêm khóa `on_behalf_of` vào snapshot (chỉ khi có, để snapshot cũ băm lại vẫn khớp); hiển thị qua `ProposalApproval::signerLabel()`.
  - Ai từng thao tác trên phiếu (actor trong nhật ký) luôn xem lại được phiếu đó.
- Báo cáo chi tiêu (`App\Services\SpendingReport`, trang `SpendingReportPage`, Excel `SpendingReportXlsx` qua route `filament.admin.reports.spending.xlsx`, thẻ `OverviewStats` trên bảng điều khiển):
  - Luôn đi qua `Proposal::visibleTo`. Tháng theo `decided_at` đổi sang giờ Việt Nam trong SQL; lọc năm bằng mốc UTC để dùng được chỉ mục.
  - Excel bằng openspout (đã khai báo trong `composer.json`), số tiền là số nguyên kèm định dạng `#,##0`, ngày là ô ngày thật; không dùng CSV.

## Quy tắc duyệt

Số cấp lấy từ bảng `approval_rules` qua `ApprovalRule::levelsFor()`: mốc trên thuộc bậc thấp hơn (đúng 3tr → 1 cấp, 3.000.001 → 2 cấp). Người duyệt ở bảng `approvers`: `project_id` NULL là dùng chung; dự án có người riêng ở một cấp thì chỉ dùng người riêng ở cấp đó.

Mặc định Claude chọn khi Wyatt giao "làm hết" (chưa được xác nhận riêng):
- Bị trả về thì nộp lại và duyệt lại từ cấp 1, số cấp tính lại theo số tiền mới.
- Người lập không tự duyệt; một người không duyệt hai cấp trong cùng lượt (`KEY_SIGN_DISTINCT_APPROVERS`).
- Ủy quyền: người ký thay duyệt ở mọi cấp/dự án của người vắng, người vắng vẫn duyệt được; tối đa 90 ngày; mỗi người vắng một ủy quyền tại một thời điểm; người đang vắng không nhận ký thay. Quyền của một người (dù tự ký hay ký thay) chỉ dùng một lần mỗi lượt; người lập không duyệt phiếu mình qua người ký thay.
- "Chữ ký số" là chữ ký điện tử nội bộ (2FA + mã TOTP khi ký + nhật ký băm), chưa dùng chứng thư số CA.

## Quy ước và an toàn

- Tiền lưu `bigint` đơn vị đồng. Không dùng số thực.
- `proposals.status/round/required_levels/current_level` không nằm trong `$fillable`; chỉ `ProposalWorkflow` đặt chúng. Model chặn sửa nội dung, và `ProposalAttachment` chặn thêm/xóa file, khi phiếu không còn là nháp hoặc bị trả về.
- `proposal_approvals` chỉ ghi thêm: trigger chặn UPDATE/DELETE/TRUNCATE. Đừng thêm code sửa hay xóa bảng này. Test muốn thử sửa lén thì tắt trigger trong transaction (xem `ProposalWorkflowTest`).
- Mọi chuỗi người dùng nhập khi hiển thị dạng HTML phải `e()` trước (ví dụ mô tả: `nl2br(e(...))`).
- Không tải gì từ CDN hay dịch vụ ngoài: font hệ thống, ảnh đại diện chữ cái tạo tại chỗ (`InitialsAvatarProvider`). CSP trong `SecurityHeaders` chặn mọi nguồn ngoài.
- Không cài Laravel Boost (bộ khung có đề nghị, đã bỏ qua).
- Giữ cho bộ triển khai chạy đúng:
  - Bảng mới cũng phải chỉ ghi thêm thì thêm tên vào `GrantRuntimeAccess::APPEND_ONLY`.
  - `DatabaseSeeder` chạy ở **mỗi** lần triển khai: phải chạy lại được nhiều lần và không ghi đè dữ liệu quản trị viên đã sửa.
  - Quay lui không lùi database: migration phải tương thích với code cũ (xóa/đổi tên cột thì tách 2 lần triển khai).
  - Máy chủ cache config: không gọi `env()` ngoài `config/`. Lịch chạy nêu giờ thì kèm `->timezone('Asia/Ho_Chi_Minh')` (app chạy UTC).

## Những điều đã vấp

- Bảng `notifications` trên PostgreSQL phải có `data` kiểu `jsonb`: Filament truy vấn `data->>'format'`.
- Avatar mặc định của Filament gọi `ui-avatars.com` (lộ tên nhân viên ra ngoài); đã thay bằng provider nội bộ.
- Test action của Filament bị `halt()`: gửi lại bằng `setActionData([...])->callMountedAction()`, không gọi `callAction` lần hai.
- Test luôn chạy trên `key_sign_test`; đã kiểm chứng rằng chạy test không đụng DB dev.
- dompdf không ngắt trang giữa một ô bảng: chữ dài trong `<td>` bị đẩy sang trang sau rồi **cắt mất**. Văn bản dài (mô tả) phải nằm trong `<div>`, không trong bảng. Đổi mẫu PDF thì thử lại với mô tả 5000 ký tự; phiếu 4 cấp nên vừa một trang A4.
- `composer` của Larabox chạy qua cmd nên mất ký tự `^` trong ràng buộc phiên bản: dùng `~` (ví dụ `"dompdf/dompdf:~3.1"`). `composer require` ở đây có thể mất hơn 5 phút.
- Pane trình duyệt tích hợp không xem được PDF (coi là file tải về và bật hộp thoại lưu cho Wyatt): kiểm tra route PDF bằng `fetch` trong trang. Trình xem PDF của Chromium thật hiển thị được cả với CSP chung (`object-src 'none'`) lẫn CSP `sandbox` của file báo giá (đã thử 2026-10-31).
- Seeder lùi đồng hồ (`Carbon::setTestNow`) phải lấy mốc ngày **trước** vòng lặp: bên trong vòng, `now()` đã là giờ giả nên trừ tháng bị cộng dồn (DemoExtrasSeeder từng đẩy phiếu về tận 2025, 2026-11-01).
- Bash tool trên máy này nuốt một lớp `\` trong heredoc: script Python/PHP có đường dẫn namespace thì viết ra file bằng Write rồi chạy, đừng nhét vào heredoc.
- Claude không đọc được `DEMO_PASSWORD` trong `.env` (bị chặn vì là mật khẩu) nên không tự đăng nhập pane trình duyệt; giao diện kiểm bằng test Livewire, cần xem tận mắt thì nhờ Wyatt đăng nhập.
- Widget Filament mặc định tải trễ (lazy) và thống kê tự gọi lại 5 giây một lần: `OverviewStats` tắt cả hai (`$isLazyLoaded = false`, `$pollingInterval = null`).

## Còn có thể làm

Ký số bằng chứng thư CA (PAdES) nếu cần giá trị pháp lý bên ngoài (cần mua chứng thư, token/ký từ xa của VNPT/Viettel… và Wyatt quyết định) · triển khai thật (cần máy chủ, tên miền, SMTP; bộ triển khai đã sẵn, chưa chạy trên Ubuntu thật).
