<?php

namespace App\Services;

use App\Filament\Resources\ApprovalDelegations\ApprovalDelegationResource;
use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\ApprovalDelegation;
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
            "{$this->signer($proposal, $by)} đã duyệt. Phiếu đang chờ cấp {$proposal->current_level} (còn ".($proposal->required_levels - $proposal->current_level + 1).' cấp).',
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
            "{$this->signer($proposal, $by)} từ chối với lý do: {$reason}",
            'danger',
        );
    }

    public function returned(Proposal $proposal, User $by, string $reason): void
    {
        $this->send(
            collect([$proposal->requester]),
            $proposal,
            "Phiếu {$proposal->code} được trả về để sửa",
            "{$this->signer($proposal, $by)} yêu cầu sửa: {$reason}",
            'warning',
        );
    }

    /** Ủy quyền mới: báo người ký thay, và báo người vắng nếu quản trị viên tạo hộ. */
    public function delegationGranted(ApprovalDelegation $delegation): void
    {
        $delegation->loadMissing(['delegator', 'delegate', 'creator']);
        $period = $this->period($delegation);
        $url = ApprovalDelegationResource::getUrl('index');

        $this->deliver(
            collect([$delegation->delegate]),
            "Bạn được ủy quyền ký thay {$delegation->delegator->name}",
            "{$period}. Bạn duyệt được các phiếu đang chờ {$delegation->delegator->name} ở mọi cấp và dự án người này phụ trách, ký bằng mã xác thực của bạn; nhật ký ghi rõ \"thay mặt\".",
            'info',
            $url,
            'Xem ủy quyền',
        );

        if ($delegation->created_by !== $delegation->delegator_id) {
            $this->deliver(
                collect([$delegation->delegator]),
                "{$delegation->delegate->name} được ủy quyền ký thay bạn",
                "{$delegation->creator->name} đã tạo ủy quyền. {$period}.",
                'info',
                $url,
                'Xem ủy quyền',
            );
        }
    }

    /** Ủy quyền bị thu hồi: báo những người liên quan, trừ chính người vừa thu hồi. */
    public function delegationRevoked(ApprovalDelegation $delegation, User $by): void
    {
        $delegation->loadMissing(['delegator', 'delegate']);

        $this->deliver(
            collect([$delegation->delegator, $delegation->delegate])->reject(fn (User $u) => $u->is($by))->values(),
            "Đã thu hồi ủy quyền ký thay {$delegation->delegator->name}",
            "{$by->name} đã thu hồi. Từ giờ {$delegation->delegate->name} không ký thay {$delegation->delegator->name} nữa.",
            'gray',
            ApprovalDelegationResource::getUrl('index'),
            'Xem ủy quyền',
        );
    }

    private function awaiting(Proposal $proposal): void
    {
        $approvers = $proposal->currentApprovers();

        $this->send(
            $approvers,
            $proposal,
            "Phiếu {$proposal->code} chờ bạn duyệt (cấp {$proposal->current_level})",
            $this->summary($proposal),
            'warning',
        );

        // Người duyệt đang vắng: báo luôn người ký thay (nếu người đó chưa nhận thông báo ở trên)
        $covering = [];
        foreach (ApprovalDelegation::activeDelegatesOf($approvers->pluck('id')) as $delegatorId => $delegate) {
            if ($delegate->id === $proposal->requester_id || $approvers->contains('id', $delegate->id)) {
                continue;
            }
            $covering[$delegate->id]['user'] = $delegate;
            $covering[$delegate->id]['for'][] = $approvers->firstWhere('id', $delegatorId)->name;
        }

        foreach ($covering as ['user' => $delegate, 'for' => $names]) {
            $this->send(
                collect([$delegate]),
                $proposal,
                "Phiếu {$proposal->code} chờ bạn duyệt thay (cấp {$proposal->current_level})",
                'Thay mặt '.implode(', ', $names).'. '.$this->summary($proposal),
                'warning',
            );
        }
    }

    /** Tên người vừa thao tác, kèm "thay mặt ..." nếu ký theo ủy quyền (lấy từ dòng nhật ký vừa ghi). */
    private function signer(Proposal $proposal, User $by): string
    {
        $entry = $proposal->approvals()->reorder('id', 'desc')->first();

        return $entry !== null && $entry->actor_id === $by->id ? $entry->signerLabel() : $by->name;
    }

    private function period(ApprovalDelegation $delegation): string
    {
        return 'Từ ngày '.$delegation->starts_on->format('d/m/Y').' đến hết ngày '.$delegation->ends_on->format('d/m/Y');
    }

    private function summary(Proposal $proposal): string
    {
        $proposal->loadMissing('project');

        return "{$proposal->project->name} · {$proposal->title} · ".Money::vnd($proposal->amount);
    }

    /** @param  Collection<int, User>  $recipients */
    private function send(Collection $recipients, Proposal $proposal, string $title, string $body, string $color): void
    {
        $this->deliver($recipients, $title, $body, $color, ProposalResource::getUrl('view', ['record' => $proposal]), 'Xem phiếu');
    }

    /** @param  Collection<int, User>  $recipients */
    private function deliver(Collection $recipients, string $title, string $body, string $color, string $url, string $actionLabel): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        InAppNotification::make()
            ->title($title)
            ->body($body)
            ->color($color)
            ->actions([Action::make('view')->label($actionLabel)->url($url)->markAsRead()])
            ->sendToDatabase($recipients);

        Notification::send($recipients, new ProposalMailNotification($title, $body, $url, $actionLabel));
    }
}
