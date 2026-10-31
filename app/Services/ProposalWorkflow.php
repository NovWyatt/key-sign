<?php

namespace App\Services;

use App\Enums\ApprovalAction;
use App\Enums\ProposalStatus;
use App\Exceptions\ProposalException;
use App\Models\ApprovalRule;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Toàn bộ chuyển trạng thái của phiếu đi qua đây. Mỗi thao tác chạy trong một transaction,
 * khóa dòng phiếu (FOR UPDATE) trước khi kiểm tra, nên hai người bấm cùng lúc không thể
 * cùng thắng; chuỗi cấp duyệt được chụp vào phiếu lúc nộp.
 */
final class ProposalWorkflow
{
    public function __construct(
        private readonly ApprovalLog $log,
        private readonly ProposalNotifier $notifier,
    ) {}

    /** Nộp phiếu (lần đầu hoặc nộp lại sau khi bị trả về): bắt đầu chuỗi duyệt từ cấp 1. */
    public function submit(Proposal $proposal, User $actor): Proposal
    {
        $proposal = DB::transaction(function () use ($proposal, $actor) {
            $p = $this->lock($proposal);

            if ($p->requester_id !== $actor->id) {
                throw new ProposalException('Chỉ người lập phiếu mới được nộp phiếu.');
            }
            if (! $p->status->isEditable()) {
                throw new ProposalException('Phiếu này đã nộp, không nộp lại được.');
            }
            if (! $p->project->is_active || ! $actor->projects()->whereKey($p->project_id)->exists()) {
                throw new ProposalException('Bạn không còn được lập đề xuất cho dự án này.');
            }
            if (! $p->quotations()->exists()) {
                throw new ProposalException('Phải đính kèm ít nhất một file báo giá trước khi nộp.');
            }

            $levels = ApprovalRule::requiredLevels($p->amount);

            if ($missing = $p->project->levelsWithoutApprover($levels)) {
                throw new ProposalException('Dự án chưa có người duyệt cho cấp '.implode(', ', $missing).'. Hãy báo quản trị viên bổ sung trước khi nộp.');
            }

            $p->forceFill([
                'code' => $p->code ?? $this->nextCode(),
                'round' => $p->round + 1,
                'status' => ProposalStatus::Pending,
                'required_levels' => $levels,
                'current_level' => 1,
                'submitted_at' => now(),
                'decided_at' => null,
            ])->save();

            $this->log->record($p, ApprovalAction::Submitted, $actor);

            return $p;
        });

        $this->safely(fn () => $this->notifier->submitted($proposal));

        return $proposal;
    }

    /** Duyệt cấp hiện tại. $signedWith ghi lại cách xác nhận để đưa vào nhật ký. */
    public function approve(Proposal $proposal, User $actor, ?string $comment = null, string $signedWith = 'session'): Proposal
    {
        $proposal = $this->decide($proposal, $actor, ApprovalAction::Approved, $comment, $signedWith);

        $this->safely(fn () => $proposal->status === ProposalStatus::Approved
            ? $this->notifier->completed($proposal)
            : $this->notifier->advanced($proposal, $actor));

        return $proposal;
    }

    public function reject(Proposal $proposal, User $actor, string $reason): Proposal
    {
        $proposal = $this->decide($proposal, $actor, ApprovalAction::Rejected, $reason);

        $this->safely(fn () => $this->notifier->rejected($proposal, $actor, $reason));

        return $proposal;
    }

    /** Trả về để người lập sửa; nộp lại thì duyệt lại từ cấp 1. */
    public function returnForRevision(Proposal $proposal, User $actor, string $reason): Proposal
    {
        $proposal = $this->decide($proposal, $actor, ApprovalAction::Returned, $reason);

        $this->safely(fn () => $this->notifier->returned($proposal, $actor, $reason));

        return $proposal;
    }

    /** Người lập (hoặc admin) rút lại phiếu đang chờ duyệt hoặc đã bị trả về. */
    public function cancel(Proposal $proposal, User $actor): Proposal
    {
        return DB::transaction(function () use ($proposal, $actor) {
            $p = $this->lock($proposal);

            if ($p->requester_id !== $actor->id && ! $actor->is_admin) {
                throw new ProposalException('Chỉ người lập phiếu mới được hủy phiếu.');
            }
            if (! in_array($p->status, [ProposalStatus::Pending, ProposalStatus::Returned], true)) {
                throw new ProposalException('Chỉ hủy được phiếu đang chờ duyệt hoặc đang bị trả về.');
            }

            $p->forceFill(['status' => ProposalStatus::Cancelled, 'current_level' => null, 'decided_at' => now()])->save();
            $this->log->record($p, ApprovalAction::Cancelled, $actor);

            return $p;
        });
    }

    /** Xóa phiếu nháp chưa từng nộp (kèm file đính kèm). Phiếu đã nộp thì chỉ hủy, không xóa. */
    public function deleteDraft(Proposal $proposal, User $actor): void
    {
        DB::transaction(function () use ($proposal, $actor) {
            $p = $this->lock($proposal);

            if ($p->requester_id !== $actor->id || $p->status !== ProposalStatus::Draft || $p->round > 0) {
                throw new ProposalException('Chỉ xóa được phiếu nháp của chính bạn và chưa từng nộp.');
            }

            $p->attachments()->get()->each->delete();
            $p->delete();
        });
    }

    private function decide(Proposal $proposal, User $actor, ApprovalAction $action, ?string $comment, string $signedWith = 'session'): Proposal
    {
        if ($action !== ApprovalAction::Approved && mb_strlen(trim((string) $comment)) < 3) {
            throw new ProposalException('Phải ghi rõ lý do.');
        }

        return DB::transaction(function () use ($proposal, $actor, $action, $comment, $signedWith) {
            $p = $this->lock($proposal);

            if ($p->status !== ProposalStatus::Pending) {
                throw new ProposalException('Phiếu không còn ở trạng thái chờ duyệt.');
            }
            if ($p->requester_id === $actor->id) {
                throw new ProposalException('Người lập phiếu không được tự duyệt phiếu của mình.');
            }
            if (! $p->canBeDecidedBy($actor)) {
                throw new ProposalException("Bạn không phải người duyệt cấp {$p->current_level} của phiếu này.");
            }
            if (config('key-sign.distinct_approvers') && $this->hasApprovedThisRound($p, $actor)) {
                throw new ProposalException('Bạn đã duyệt một cấp trước của phiếu này. Mỗi cấp phải do một người khác duyệt.');
            }

            $level = $p->current_level;
            $this->log->record($p, $action, $actor, $level, $comment, $signedWith);

            $p->forceFill(match (true) {
                $action === ApprovalAction::Approved && $level < $p->required_levels => [
                    'current_level' => $level + 1,
                ],
                $action === ApprovalAction::Approved => [
                    'status' => ProposalStatus::Approved, 'current_level' => null, 'decided_at' => now(),
                ],
                $action === ApprovalAction::Rejected => [
                    'status' => ProposalStatus::Rejected, 'current_level' => null, 'decided_at' => now(),
                ],
                default => [
                    'status' => ProposalStatus::Returned, 'current_level' => null,
                ],
            })->save();

            return $p;
        });
    }

    private function hasApprovedThisRound(Proposal $p, User $actor): bool
    {
        return ProposalApproval::query()
            ->where('proposal_id', $p->id)
            ->where('round', $p->round)
            ->where('action', ApprovalAction::Approved->value)
            ->where('actor_id', $actor->id)
            ->exists();
    }

    private function lock(Proposal $proposal): Proposal
    {
        return Proposal::query()->with('project')->lockForUpdate()->findOrFail($proposal->getKey());
    }

    /** Mã phiếu DX-năm-số, tăng nguyên tử bằng một câu lệnh nên không trùng kể cả khi nộp đồng thời. */
    private function nextCode(): string
    {
        $year = (int) now('Asia/Ho_Chi_Minh')->format('Y');

        $row = DB::selectOne(
            'insert into proposal_counters (year, last_number) values (?, 1)
             on conflict (year) do update set last_number = proposal_counters.last_number + 1
             returning last_number',
            [$year],
        );

        return sprintf('DX-%d-%04d', $year, $row->last_number);
    }

    /** Gửi thông báo lỗi (mail, hàng đợi...) không được làm hỏng việc duyệt đã ghi xong. */
    private function safely(callable $notify): void
    {
        rescue($notify, report: true);
    }
}
