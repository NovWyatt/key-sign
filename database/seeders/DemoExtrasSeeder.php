<?php

namespace Database\Seeders;

use App\Models\ApprovalDelegation;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ApprovalDelegations;
use App\Services\AttachmentStorage;
use App\Services\ProposalWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Phần mẫu thêm cho DemoSeeder: phiếu đã duyệt ở 4 tháng trước (để báo cáo chi tiêu có số liệu)
 * và một ủy quyền đang có hiệu lực (Hà nghỉ phép, Dung ký thay cấp 3). DemoSeeder tự gọi; database
 * demo tạo từ trước thì chạy riêng được:  php artisan db:seed --class=DemoExtrasSeeder
 */
class DemoExtrasSeeder extends Seeder
{
    public function run(ProposalWorkflow $workflow, AttachmentStorage $storage, ApprovalDelegations $delegations): void
    {
        if (app()->isProduction() || ! User::query()->where('email', 'an@demo.test')->exists()) {
            $this->command->error('Chỉ chạy trên máy dev, sau DemoSeeder.');

            return;
        }
        if (ApprovalDelegation::query()->exists()) {
            $this->command->warn('Phần mẫu thêm đã có, bỏ qua.');

            return;
        }

        $people = User::query()->where('email', 'like', '%@demo.test')->get()->keyBy(fn (User $u) => Str::before($u->email, '@'));
        $projects = Project::query()->whereIn('code', ['SR', 'GP', 'LT'])->get()->keyBy('code');

        // [tháng trước (1–4), ngày, dự án, người lập, số tiền, loại, đề xuất, người duyệt lần lượt, từ chối ở cấp cuối?]
        $history = [
            [4, 8, 'SR', 'an', 2_800_000, 'purchase', 'Mua hóa chất vệ sinh bể nước ngầm', ['cuong'], false],
            [4, 21, 'GP', 'binh', 6_400_000, 'repair', 'Sửa máy bơm tăng áp tầng mái', ['dung', 'duc', 'ha'], false],
            [3, 5, 'LT', 'binh', 1_900_000, 'purchase', 'Mua 10 thùng rác phân loại', ['dung'], false],
            [3, 19, 'SR', 'an', 11_200_000, 'repair', 'Bảo trì cáp thang máy số 1', ['cuong', 'duc', 'ha', 'hung'], false],
            [2, 10, 'GP', 'binh', 4_600_000, 'purchase', 'Mua 4 camera hành lang', ['dung', 'duc'], false],
            [2, 25, 'LT', 'an', 7_300_000, 'repair', 'Chống thấm sân thượng block B', ['dung', 'duc'], true],
            [1, 14, 'SR', 'an', 3_000_000, 'purchase', 'Mua 12 đèn chiếu sáng sự cố', ['cuong'], false],
            [1, 28, 'GP', 'binh', 9_800_000, 'repair', 'Sửa tủ trung tâm báo cháy', ['dung', 'duc', 'ha'], false],
        ];

        // Lấy mốc trước vòng lặp: bên trong đồng hồ bị lùi, now() không còn là hôm nay
        $thisMonth = now('Asia/Ho_Chi_Minh')->startOfMonth();

        foreach ($history as [$monthsAgo, $day, $code, $by, $amount, $category, $title, $approvers, $rejectLast]) {
            // Lùi đồng hồ về lúc đó để nhật ký và ngày duyệt mang đúng tháng (chuỗi băm vẫn hợp lệ)
            $at = $thisMonth->clone()->subMonths($monthsAgo)->day($day)->setTime(9, 0);
            Carbon::setTestNow($at);

            $requester = $people[$by];
            $proposal = Proposal::create([
                'project_id' => $projects[$code]->id, 'requester_id' => $requester->id, 'title' => $title,
                'description' => "{$title}.\nBáo giá kèm theo.", 'category' => $category, 'amount' => $amount,
            ]);
            $path = 'proposals/tmp/'.Str::random(40).'.pdf';
            Storage::disk(config('key-sign.attachments.disk'))->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
            $storage->register($proposal, $requester, $path, "Báo giá - {$title}.pdf");
            $proposal = $workflow->submit($proposal, $requester);

            foreach ($approvers as $i => $login) {
                Carbon::setTestNow($at->clone()->addDays($i + 1));
                $proposal = $rejectLast && $i === count($approvers) - 1
                    ? $workflow->reject($proposal, $people[$login], 'Để sang năm sau, gộp với hạng mục chống thấm block A.')
                    : $workflow->approve($proposal, $people[$login]);
            }
        }

        Carbon::setTestNow();

        // Hà (cấp 3) nghỉ phép một tuần, Dung ký thay: phiếu bơm nước Sunrise đang chờ cấp 3 hiện trong "Chờ tôi duyệt" của Dung
        $delegations->grant($people['ha'], $people['ha'], $people['dung'],
            now('Asia/Ho_Chi_Minh'), now('Asia/Ho_Chi_Minh')->addDays(6), 'Nghỉ phép năm');

        $this->command->info('Đã thêm 8 phiếu ở 4 tháng trước và một ủy quyền (Hà ủy quyền cho Dung).');
    }
}
