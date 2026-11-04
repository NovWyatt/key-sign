<?php

namespace App\Filament\Widgets;

use App\Enums\ProposalStatus;
use App\Filament\Pages\SpendingReportPage;
use App\Filament\Resources\ApprovalDelegations\ApprovalDelegationResource;
use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\ApprovalDelegation;
use App\Models\Proposal;
use App\Services\SpendingReport;
use App\Support\Money;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Thẻ số liệu trên bảng điều khiển: việc đang chờ mình, tiền đã duyệt, ủy quyền đang chạy. */
class OverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = -2;

    // Vài truy vấn nhỏ: hiện ngay cùng trang, khỏi thêm một lượt tải sau
    protected static ?bool $isLazyLoaded = false;

    // Số liệu đổi theo thao tác của người khác nhưng không cần từng giây; tải lại trang là đủ
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $user = auth()->user();
        $proposals = ProposalResource::getUrl('index');
        $stats = [];

        $incoming = ApprovalDelegation::query()->active()->where('delegate_id', $user->id)->with('delegator')->get();
        $outgoing = ApprovalDelegation::query()->active()->where('delegator_id', $user->id)->with('delegate')->first();

        if ($user->approverAssignments()->exists() || $incoming->isNotEmpty()) {
            $awaiting = Proposal::query()->awaitingDecisionBy($user)->count();
            $stats[] = Stat::make('Chờ bạn duyệt', $awaiting)
                ->description($awaiting > 0 ? 'Bấm để mở danh sách' : 'Không có phiếu nào')
                ->icon(Heroicon::OutlinedClock)
                ->color($awaiting > 0 ? 'warning' : 'gray')
                ->url($proposals.'?tab=awaiting');
        }

        if ($user->projects()->exists()) {
            $mine = Proposal::query()->where('requester_id', $user->id)->where('status', ProposalStatus::Pending->value)->count();
            $stats[] = Stat::make('Phiếu của bạn đang chờ duyệt', $mine)
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->url($proposals.'?tab=mine');
        }

        $report = app(SpendingReport::class);
        $month = $report->approvedThisMonth($user);
        $stats[] = Stat::make('Đã duyệt tháng '.now('Asia/Ho_Chi_Minh')->format('m/Y'), Money::vnd($month['amount']))
            ->description("{$month['count']} phiếu · xem báo cáo")
            ->icon(Heroicon::OutlinedChartBar)
            ->color('success')
            ->url(SpendingReportPage::getUrl());

        if ($incoming->isNotEmpty()) {
            $stats[] = Stat::make('Bạn đang ký thay', $incoming->pluck('delegator.name')->implode(', '))
                ->description('Đến hết ngày '.$incoming->min('ends_on')->format('d/m/Y'))
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('info')
                ->url(ApprovalDelegationResource::getUrl('index'));
        }

        if ($outgoing !== null) {
            $stats[] = Stat::make('Bạn đang ủy quyền cho', $outgoing->delegate->name)
                ->description('Đến hết ngày '.$outgoing->ends_on->format('d/m/Y'))
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('info')
                ->url(ApprovalDelegationResource::getUrl('index'));
        }

        return $stats;
    }
}
