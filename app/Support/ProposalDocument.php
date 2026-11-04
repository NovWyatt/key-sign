<?php

namespace App\Support;

use App\Enums\ApprovalAction;
use App\Enums\ProposalCategory;
use App\Models\ProposalApproval;
use Illuminate\Support\Number;

/**
 * Nội dung phiếu "tính đến" một dòng nhật ký: lấy từ snapshot của dòng đó, không từ bảng proposals.
 * Bản PDF in theo dòng mới nhất và mang mã băm của dòng ấy trong QR; trang kiểm tra dựng lại đúng
 * nội dung này từ mã băm, nên giấy và màn hình luôn nói về cùng một phiên bản.
 */
final class ProposalDocument
{
    /**
     * @return array{
     *     code: string, heading: string, project: string, requester: string, category: string, title: string, description: string,
     *     amount: string, amount_words: string, round: int, required_levels: int, submitted_at: ?string,
     *     submitted_by: ?string, as_of: string, hash: string,
     *     status: array{tone: string, label: string},
     *     attachments: list<array{name: string, size: string, sha256: string}>,
     *     steps: list<array{level: int, state: string, name: ?string, position: ?string, on_behalf_of: ?string, at: ?string, signed_with: ?string, comment: ?string}>
     * }
     */
    public static function asOf(ProposalApproval $entry): array
    {
        $snapshot = $entry->snapshot;
        $proposal = $snapshot['proposal'];
        $required = (int) $proposal['required_levels'];

        // Các dòng cùng lượt nộp, tính đến dòng đang xét
        $round = ProposalApproval::query()
            ->where('proposal_id', $entry->proposal_id)
            ->where('round', $entry->round)
            ->where('id', '<=', $entry->id)
            ->orderBy('id')
            ->get();

        $submitted = $round->firstWhere('action', ApprovalAction::Submitted);
        $decisions = $round->filter(fn (ProposalApproval $e) => $e->action->isDecision())->keyBy('level');
        $status = self::status($entry, $required);
        $waitingLevel = $status['tone'] === 'pending' ? ($entry->action === ApprovalAction::Submitted ? 1 : $entry->level + 1) : null;

        $steps = [];
        for ($level = 1; $level <= $required; $level++) {
            $decision = $decisions->get($level);
            $steps[] = $decision === null
                ? ['level' => $level, 'state' => $level === $waitingLevel ? 'current' : ($waitingLevel !== null ? 'waiting' : 'void'),
                    'name' => null, 'position' => null, 'on_behalf_of' => null, 'at' => null, 'signed_with' => null, 'comment' => null]
                : ['level' => $level, 'state' => $decision->action->value,
                    'name' => $decision->snapshot['actor']['name'],
                    'position' => $decision->snapshot['actor']['position'] ?? null,
                    'on_behalf_of' => $decision->onBehalfOf()['name'] ?? null,
                    'at' => self::time($decision),
                    'signed_with' => $decision->snapshot['signed_with'] ?? null,
                    'comment' => $decision->comment];
        }

        $category = ProposalCategory::tryFrom($proposal['category']);

        return [
            'code' => $proposal['code'],
            'heading' => match ($category) {
                ProposalCategory::Purchase => 'Phiếu đề xuất mua sắm',
                ProposalCategory::Repair => 'Phiếu đề xuất sửa chữa',
                default => 'Phiếu đề xuất',
            },
            'project' => $proposal['project']['code'].' – '.$proposal['project']['name'],
            'requester' => $proposal['requester']['name'],
            'category' => $category?->getLabel() ?? $proposal['category'],
            'title' => $proposal['title'],
            'description' => $proposal['description'],
            'amount' => Money::vnd((int) $proposal['amount']),
            'amount_words' => Money::words((int) $proposal['amount']),
            'round' => (int) $proposal['round'],
            'required_levels' => $required,
            'submitted_at' => $submitted ? self::time($submitted) : null,
            'submitted_by' => $submitted?->snapshot['actor']['name'],
            'as_of' => self::time($entry),
            'hash' => $entry->hash,
            'status' => $status,
            'attachments' => collect($snapshot['attachments'])
                ->map(fn (array $a) => ['name' => $a['name'], 'size' => Number::fileSize((int) $a['size'], maxPrecision: 1), 'sha256' => $a['sha256']])
                ->values()
                ->all(),
            'steps' => $steps,
        ];
    }

    /** "9f86d081884c..." -> "9f86d081 884c7d65 ..." để đọc và so bằng mắt dễ hơn. */
    public static function groupHash(string $hash): string
    {
        return implode(' ', str_split($hash, 8));
    }

    /** @return array{tone: string, label: string} */
    private static function status(ProposalApproval $entry, int $required): array
    {
        return match ($entry->action) {
            ApprovalAction::Submitted => ['tone' => 'pending', 'label' => "Đang chờ cấp 1/{$required} duyệt"],
            ApprovalAction::Approved => $entry->level >= $required
                ? ['tone' => 'approved', 'label' => "Đã duyệt đủ {$required}/{$required} cấp"]
                : ['tone' => 'pending', 'label' => 'Đang chờ cấp '.($entry->level + 1)."/{$required} duyệt"],
            ApprovalAction::Rejected => ['tone' => 'rejected', 'label' => "Bị từ chối ở cấp {$entry->level}"],
            ApprovalAction::Returned => ['tone' => 'returned', 'label' => "Bị trả về ở cấp {$entry->level} để sửa"],
            ApprovalAction::Cancelled => ['tone' => 'cancelled', 'label' => 'Đã hủy'],
        };
    }

    private static function time(ProposalApproval $entry): string
    {
        return $entry->created_at->clone()->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i');
    }
}
