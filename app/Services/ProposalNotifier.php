<?php

namespace App\Services;

use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalMailNotification;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification as InAppNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Báo cho đúng người ở mỗi bước: chuông trong ứng dụng (ngay) và email (qua hàng đợi). */
final class ProposalNotifier
{
    /** Phiếu vừa nộp: báo người duyệt cấp 1. */
    public function submitted(Proposal $proposal): void
    {
        $this->awaiting($proposal);
    }

    /** Một cấp vừa duyệt xong, còn cấp sau: báo người duyệt cấp kế và cho người lập biết tiến độ. */
    public function advanced(Proposal $proposal, User $by): void
    {
        $this->awaiting($proposal);

        $this->send(
            collect([$proposal->requester]),
            $proposal,
            "Phiếu {$proposal->code} đã qua cấp ".($proposal->current_level - 1),
            "{$by->name} đã duyệt. Phiếu đang chờ cấp {$proposal->current_level} (còn ".($proposal->required_levels - $proposal->current_level + 1).' cấp).',
            'info',
        );
    }

    /** Hết chuỗi duyệt: báo người lập. */
    public function completed(Proposal $proposal): void
    {
        $this->send(
            collect([$proposal->requester]),
            $proposal,
            "Phiếu {$proposal->code} đã được duyệt",
            'Phiếu đã qua đủ '.$proposal->required_levels.' cấp duyệt. '.$this->summary($proposal),
            'success',
        );
    }

    public function rejected(Proposal $proposal, User $by, string $reason): void
    {
        $this->send(
            collect([$proposal->requester]),
            $proposal,
            "Phiếu {$proposal->code} bị từ chối",
            "{$by->name} từ chối với lý do: {$reason}",
            'danger',
        );
    }

    public function returned(Proposal $proposal, User $by, string $reason): void
    {
        $this->send(
            collect([$proposal->requester]),
            $proposal,
            "Phiếu {$proposal->code} được trả về để sửa",
            "{$by->name} yêu cầu sửa: {$reason}",
            'warning',
        );
    }

    private function awaiting(Proposal $proposal): void
    {
        $this->send(
            $proposal->currentApprovers(),
            $proposal,
            "Phiếu {$proposal->code} chờ bạn duyệt (cấp {$proposal->current_level})",
            $this->summary($proposal),
            'warning',
        );
    }

    private function summary(Proposal $proposal): string
    {
        $proposal->loadMissing('project');

        return "{$proposal->project->name} · {$proposal->title} · ".Money::vnd($proposal->amount);
    }

    /** @param  Collection<int, User>  $recipients */
    private function send(Collection $recipients, Proposal $proposal, string $title, string $body, string $color): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        $url = ProposalResource::getUrl('view', ['record' => $proposal]);

        InAppNotification::make()
            ->title($title)
            ->body($body)
            ->color($color)
            ->actions([Action::make('view')->label('Xem phiếu')->url($url)->markAsRead()])
            ->sendToDatabase($recipients);

        Notification::send($recipients, new ProposalMailNotification($title, $body, $url));
    }
}
