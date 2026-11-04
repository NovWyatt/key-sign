<?php

namespace App\Support;

use App\Enums\ApprovalAction;
use App\Enums\ProposalStatus;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRule;
use App\Models\Proposal;
use App\Models\User;
use InvalidArgumentException;

/** Dựng chuỗi các cấp duyệt của một phiếu (ai đã duyệt, đang chờ ai, còn cấp nào) cho màn hình chi tiết. */
final class ProposalProgress
{
    /**
     * @return array{summary: string, steps: list<array{level: int, state: string, who: string, missing: bool, at: ?string, comment: ?string}>}
     */
    public static function for(Proposal $proposal): array
    {
        $proposal->loadMissing('project');

        // Chưa từng nộp: chỉ có thể nói trước phiếu sẽ cần mấy cấp và ai sẽ duyệt
        if ($proposal->round === 0) {
            return self::preview($proposal);
        }

        $decisions = $proposal->approvals()
            ->where('round', $proposal->round)
            ->whereIn('action', array_map(fn (ApprovalAction $a) => $a->value, array_filter(ApprovalAction::cases(), fn (ApprovalAction $a) => $a->isDecision())))
            ->get()
            ->keyBy('level');

        $steps = [];
        for ($level = 1; $level <= $proposal->required_levels; $level++) {
            $decision = $decisions->get($level);

            $steps[] = match (true) {
                $decision !== null => [
                    'level' => $level,
                    'state' => $decision->action->value, // approved | rejected | returned
                    'who' => $decision->signerLabel().(filled($decision->snapshot['actor']['position'] ?? null) ? " · {$decision->snapshot['actor']['position']}" : ''),
                    'missing' => false,
                    'at' => $decision->created_at->clone()->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
                    'comment' => $decision->comment,
                ],
                $proposal->status === ProposalStatus::Pending && $level === $proposal->current_level => self::step($proposal, $level, 'current'),
                $proposal->status === ProposalStatus::Pending => self::step($proposal, $level, 'waiting'),
                default => ['level' => $level, 'state' => 'void', 'who' => '', 'missing' => false, 'at' => null, 'comment' => null],
            };
        }

        return ['summary' => self::summary($proposal), 'steps' => $steps];
    }

    private static function preview(Proposal $proposal): array
    {
        try {
            $levels = ApprovalRule::requiredLevels($proposal->amount);
        } catch (InvalidArgumentException) {
            return ['summary' => 'Chưa nhập số tiền hợp lệ nên chưa xác định được số cấp duyệt.', 'steps' => []];
        }

        $steps = [];
        for ($level = 1; $level <= $levels; $level++) {
            $steps[] = self::step($proposal, $level, 'planned');
        }

        return ['summary' => "Với số tiền này phiếu sẽ cần {$levels} cấp duyệt.", 'steps' => $steps];
    }

    private static function step(Proposal $proposal, int $level, string $state): array
    {
        $approvers = $proposal->project->approverUsers($level);
        $covering = ApprovalDelegation::activeDelegatesOf($approvers->pluck('id'));
        $names = $approvers->map(fn (User $u) => $covering->has($u->id) ? "{$u->name} (vắng, {$covering[$u->id]->name} ký thay)" : $u->name);

        return [
            'level' => $level,
            'state' => $state,
            'who' => $names->take(3)->implode(', ').($names->count() > 3 ? '…' : ''),
            'missing' => $names->isEmpty(),
            'at' => null,
            'comment' => null,
        ];
    }

    private static function summary(Proposal $proposal): string
    {
        return match ($proposal->status) {
            ProposalStatus::Pending => "Đang chờ cấp {$proposal->current_level}/{$proposal->required_levels}.",
            ProposalStatus::Approved => "Đã qua đủ {$proposal->required_levels} cấp duyệt.",
            ProposalStatus::Rejected => 'Phiếu đã bị từ chối.',
            ProposalStatus::Returned => 'Phiếu được trả về, chờ người lập sửa và nộp lại (duyệt lại từ cấp 1).',
            ProposalStatus::Cancelled => 'Phiếu đã được hủy.',
            ProposalStatus::Draft => 'Phiếu chưa nộp.',
        };
    }
}
