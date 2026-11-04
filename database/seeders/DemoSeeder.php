<?php

namespace Database\Seeders;

use App\Models\Approver;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AttachmentStorage;
use App\Services\ProposalWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu để xem thử app trên máy dev:  php artisan db:seed --class=DemoSeeder
 * Mọi tài khoản mẫu (…@demo.test) dùng mật khẩu DEMO_PASSWORD trong .env. Phiếu mẫu đi qua đúng
 * luồng duyệt thật (ký bằng phiên đăng nhập, không có mã TOTP). Không chạy trên production.
 */
class DemoSeeder extends Seeder
{
    public function run(ProposalWorkflow $workflow, AttachmentStorage $storage): void
    {
        $password = config('key-sign.demo_password');

        if (app()->isProduction() || blank($password)) {
            $this->command->error('Chỉ chạy trên máy dev và phải đặt DEMO_PASSWORD trong .env.');

            return;
        }
        if (User::query()->where('email', 'like', '%@demo.test')->exists()) {
            $this->command->warn('Dữ liệu mẫu đã có, bỏ qua.');

            return;
        }

        $this->call(ApprovalRuleSeeder::class);

        $user = fn (string $login, string $name, string $position, bool $admin = false) => User::create([
            'name' => $name, 'email' => "{$login}@demo.test", 'position' => $position,
            'password' => $password, 'is_admin' => $admin, 'is_active' => true,
        ]);

        $user('quantri', 'Quản trị viên', 'Phòng Hành chính', admin: true);
        $an = $user('an', 'Nguyễn Văn An', 'Kỹ thuật viên BQL Sunrise Tower');
        $binh = $user('binh', 'Trần Thị Bình', 'Kế toán BQL Green Park');
        $cuong = $user('cuong', 'Lê Văn Cường', 'Trưởng BQL Sunrise Tower');
        $dung = $user('dung', 'Phạm Thu Dung', 'Trưởng phòng Kỹ thuật');
        $duc = $user('duc', 'Hoàng Minh Đức', 'Kế toán trưởng');
        $ha = $user('ha', 'Vũ Thị Hà', 'Phó Tổng Giám đốc');
        $hung = $user('hung', 'Đỗ Quang Hùng', 'Tổng Giám đốc');

        $sunrise = Project::create(['code' => 'SR', 'name' => 'Chung cư Sunrise Tower', 'address' => '12 Nguyễn Hữu Thọ, Quận 7']);
        $green = Project::create(['code' => 'GP', 'name' => 'Chung cư Green Park', 'address' => '88 Phạm Văn Đồng, Thủ Đức']);
        $lotus = Project::create(['code' => 'LT', 'name' => 'Chung cư Lotus Residence', 'address' => '5 Lê Văn Lương, Nhà Bè']);
        $sunrise->members()->attach($an);
        $green->members()->attach($binh);
        $lotus->members()->attach([$an->id, $binh->id]);

        // Cấp 1–4 dùng chung toàn công ty; riêng Sunrise có trưởng BQL duyệt cấp 1
        foreach ([1 => $dung, 2 => $duc, 3 => $ha, 4 => $hung] as $level => $approver) {
            Approver::create(['project_id' => null, 'level' => $level, 'user_id' => $approver->id]);
        }
        Approver::create(['project_id' => $sunrise->id, 'level' => 1, 'user_id' => $cuong->id]);

        $make = function (User $by, Project $project, int $amount, string $category, string $title, string $description) use ($storage): Proposal {
            $proposal = Proposal::create([
                'project_id' => $project->id, 'requester_id' => $by->id, 'title' => $title,
                'description' => $description, 'category' => $category, 'amount' => $amount,
            ]);

            $path = 'proposals/tmp/'.Str::random(40).'.pdf';
            Storage::disk(config('key-sign.attachments.disk'))->put($path, $this->pdf($title, $amount));
            $storage->register($proposal, $by, $path, "Báo giá - {$title}.pdf");

            return $proposal;
        };

        // 1. Nháp, chưa nộp
        $make($an, $sunrise, 2_500_000, 'purchase', 'Mua 2 bình chữa cháy CO2 cho sảnh tầng 1',
            "Hai bình ở sảnh đã hết hạn kiểm định tháng 9.\nBáo giá của Công ty PCCC An Phát.");

        // 2. Chờ cấp 1 (Green Park dùng người duyệt chung: Phạm Thu Dung)
        $workflow->submit($make($binh, $green, 4_200_000, 'repair', 'Sửa cửa cuốn tầng hầm B1',
            "Motor cửa cuốn kêu to và kẹt khi đóng.\nThay motor và bộ điều khiển."), $binh);

        // 3. Đã qua cấp 1, 2; đang chờ cấp 3
        $pump = $workflow->submit($make($an, $sunrise, 8_750_000, 'repair', 'Thay bơm nước sinh hoạt số 2',
            "Bơm số 2 cháy cuộn dây, hiện chỉ chạy một bơm.\nThay bơm Ebara 7,5 kW cùng công suất."), $an);
        $pump = $workflow->approve($pump, $cuong, 'Cần làm gấp.');
        $workflow->approve($pump, $duc, 'Giá hợp lý, đã so 2 nhà cung cấp.');

        // 4. Đã duyệt đủ 4 cấp
        $paint = $workflow->submit($make($binh, $green, 12_600_000, 'repair', 'Sơn lại hành lang tầng 5 đến tầng 8',
            "Tường hành lang bong tróc, cư dân phản ánh nhiều lần.\nSơn Dulux 2 lớp, 1.200 m²."), $binh);
        foreach ([$dung, $duc, $ha, $hung] as $approver) {
            $paint = $workflow->approve($paint, $approver);
        }

        // 5. Bị trả về để sửa
        $led = $workflow->submit($make($an, $lotus, 3_800_000, 'purchase', 'Mua 40 bóng đèn LED hành lang',
            'Thay bóng huỳnh quang cũ bằng LED tuýp 1,2 m để tiết kiệm điện.'), $an);
        $led = $workflow->approve($led, $dung);
        $workflow->returnForRevision($led, $duc, 'Cần thêm một báo giá đối chứng.');

        // 6. Bị từ chối
        $plants = $workflow->submit($make($binh, $lotus, 1_500_000, 'purchase', 'Mua cây cảnh trang trí sảnh',
            'Mua 6 chậu cây kim ngân lớn đặt ở sảnh và thang máy.'), $binh);
        $workflow->reject($plants, $dung, 'Chưa cần thiết trong quý này.');

        $this->command->info('Đã tạo 8 tài khoản …@demo.test (mật khẩu: DEMO_PASSWORD trong .env), 3 dự án, 6 phiếu mẫu.');

        $this->call(DemoExtrasSeeder::class);
    }

    /** Một trang PDF tối thiểu nhưng hợp lệ (đủ bảng xref) để mở xem được trong trình duyệt. */
    private function pdf(string $title, int $amount): string
    {
        $text = addcslashes(Str::ascii("BAO GIA: {$title} - ".number_format($amount, 0, ',', '.').' VND'), '()\\');
        $stream = "BT /F1 14 Tf 50 780 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
