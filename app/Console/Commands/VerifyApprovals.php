<?php

namespace App\Console\Commands;

use App\Models\Proposal;
use App\Services\ApprovalLog;
use Illuminate\Console\Command;

class VerifyApprovals extends Command
{
    protected $signature = 'approvals:verify';

    protected $description = 'Tính lại chuỗi băm nhật ký duyệt của mọi phiếu đã nộp, báo phiếu nào bị sửa';

    public function handle(ApprovalLog $log): int
    {
        $checked = 0;
        $broken = 0;

        Proposal::query()->where('round', '>', 0)->orderBy('id')->each(function (Proposal $proposal) use ($log, &$checked, &$broken) {
            $checked++;
            $result = $log->verify($proposal);

            if (! $result['ok']) {
                $broken++;
                $this->error("{$proposal->code}: bản ghi #{$result['broken_at']}: {$result['reason']}");
            }
        });

        if ($broken > 0) {
            $this->error("Có {$broken}/{$checked} phiếu có nhật ký bị sửa.");

            return self::FAILURE;
        }

        $this->info("Đã kiểm tra {$checked} phiếu: nhật ký toàn vẹn.");

        return self::SUCCESS;
    }
}
