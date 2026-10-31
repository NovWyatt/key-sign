<?php

namespace App\Console\Commands;

use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalMailNotification;
use App\Services\ApprovalLog;
use Filament\Actions\Action;
use Filament\Notifications\Notification as InAppNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class VerifyApprovals extends Command
{
    protected $signature = 'approvals:verify';

    protected $description = 'Tính lại chuỗi băm nhật ký duyệt của mọi phiếu đã nộp, báo phiếu nào bị sửa';

    public function handle(ApprovalLog $log): int
    {
        $checked = 0;
        $broken = [];

        Proposal::query()->where('round', '>', 0)->orderBy('id')->each(function (Proposal $proposal) use ($log, &$checked, &$broken) {
            $checked++;
            $result = $log->verify($proposal);

            if (! $result['ok']) {
                $broken[] = $proposal;
                $this->error("{$proposal->code}: bản ghi #{$result['broken_at']}: {$result['reason']}");
            }
        });

        if ($broken !== []) {
            $this->error('Có '.count($broken)."/{$checked} phiếu có nhật ký bị sửa.");
            $this->alertAdmins($broken);

            return self::FAILURE;
        }

        $this->info("Đã kiểm tra {$checked} phiếu: nhật ký toàn vẹn.");

        return self::SUCCESS;
    }

    /**
     * Lịch chạy lúc 2h sáng không ai đọc output, nên báo thẳng cho quản trị viên (chuông + email).
     *
     * @param  list<Proposal>  $broken
     */
    private function alertAdmins(array $broken): void
    {
        $codes = collect($broken)->pluck('code')->join(', ');
        Log::critical("Nhật ký duyệt bị sửa: {$codes}");

        $admins = User::query()->where('is_admin', true)->where('is_active', true)->get();
        if ($admins->isEmpty()) {
            return;
        }

        $title = 'Nhật ký duyệt có dấu hiệu bị sửa';
        $body = "Chuỗi băm không khớp ở phiếu: {$codes}. Kiểm tra lại với bản sao lưu và nhật ký máy chủ.";
        $url = ProposalResource::getUrl('view', ['record' => $broken[0]]);

        InAppNotification::make()
            ->danger()
            ->title($title)
            ->body($body)
            ->actions([Action::make('view')->label('Xem phiếu')->url($url)->markAsRead()])
            ->sendToDatabase($admins);

        Notification::send($admins, new ProposalMailNotification($title, $body, $url));
    }
}
