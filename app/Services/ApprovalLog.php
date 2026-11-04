<?php

namespace App\Services;

use App\Enums\ApprovalAction;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Ghi và kiểm tra nhật ký duyệt. Mỗi dòng mang snapshot nội dung phiếu (kèm SHA-256 từng file
 * báo giá) tại thời điểm đó, và băm nối với dòng trước của cùng phiếu. Sửa hay xóa một dòng cũ
 * làm gãy chuỗi; trigger trong database còn chặn luôn UPDATE/DELETE/TRUNCATE.
 */
final class ApprovalLog
{
    /**
     * Phải gọi trong transaction đang giữ khóa dòng của $proposal, để hai lần ghi cùng lúc
     * không lấy chung một prev_hash (unique index (proposal_id, prev_hash) là chốt cuối).
     *
     * @param  string  $signedWith  'totp' khi người duyệt nhập mã xác thực, 'session' khi chỉ dựa vào phiên đăng nhập
     * @param  ?User  $onBehalfOf  người vắng mà $actor ký thay theo ủy quyền; null khi tự ký
     */
    public function record(
        Proposal $proposal,
        ApprovalAction $action,
        User $actor,
        ?int $level = null,
        ?string $comment = null,
        string $signedWith = 'session',
        ?User $onBehalfOf = null,
    ): ProposalApproval {
        $proposal->loadMissing(['project', 'requester']);
        $comment = filled($comment) ? trim($comment) : null;
        $createdAt = now()->utc()->startOfSecond(); // cột timestamp(0): giữ đúng đến giây để băm lại được

        $snapshot = [
            'proposal' => [
                'id' => $proposal->id,
                'code' => $proposal->code,
                'project' => [
                    'id' => $proposal->project->id,
                    'code' => $proposal->project->code,
                    'name' => $proposal->project->name,
                ],
                'requester' => [
                    'id' => $proposal->requester->id,
                    'name' => $proposal->requester->name,
                    'email' => $proposal->requester->email,
                ],
                'title' => $proposal->title,
                'description' => $proposal->description,
                'category' => $proposal->category->value,
                'amount' => $proposal->amount,
                'round' => $proposal->round,
                'required_levels' => $proposal->required_levels,
            ],
            'attachments' => $proposal->attachments()->orderBy('id')->get()
                ->map(fn ($a) => ['kind' => $a->kind, 'name' => $a->original_name, 'sha256' => $a->sha256, 'size' => $a->size])
                ->all(),
            'actor' => [
                'id' => $actor->id,
                'name' => $actor->name,
                'email' => $actor->email,
                'position' => $actor->position,
            ],
            'signed_with' => $signedWith,
        ];

        // Chỉ thêm khóa khi ký thay: snapshot của các dòng cũ giữ nguyên dạng nên vẫn băm lại khớp
        if ($onBehalfOf !== null) {
            $snapshot['on_behalf_of'] = [
                'id' => $onBehalfOf->id,
                'name' => $onBehalfOf->name,
                'email' => $onBehalfOf->email,
                'position' => $onBehalfOf->position,
            ];
        }

        $contentHash = self::contentHash($snapshot);
        $previous = ProposalApproval::query()->where('proposal_id', $proposal->id)->orderByDesc('id')->value('hash');

        $entry = new ProposalApproval([
            'proposal_id' => $proposal->id,
            'round' => $proposal->round,
            'level' => $level,
            'action' => $action,
            'actor_id' => $actor->id,
            'comment' => $comment,
            'snapshot' => $snapshot,
            'content_hash' => $contentHash,
            'prev_hash' => $previous,
            'hash' => self::entryHash($previous, $contentHash, $proposal->id, $proposal->round, $level, $action->value, $actor->id, $comment, $createdAt->format('Y-m-d\TH:i:s\Z')),
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500, '') ?: null,
        ]);
        $entry->created_at = $createdAt;
        $entry->save();

        return $entry;
    }

    /**
     * Tính lại toàn bộ chuỗi băm của một phiếu và so với giá trị đã lưu.
     *
     * @return array{ok: bool, checked: int, broken_at: ?int, reason: ?string}
     */
    public function verify(Proposal $proposal): array
    {
        $previous = null;
        $checked = 0;

        foreach ($proposal->approvals()->get() as $entry) {
            $checked++;

            $reason = match (true) {
                $entry->prev_hash !== $previous => 'chuỗi băm bị đứt: dòng này không nối với dòng trước',
                self::contentHash($entry->snapshot) !== $entry->content_hash => 'nội dung snapshot đã bị thay đổi',
                self::entryHash(
                    $entry->prev_hash, $entry->content_hash, $entry->proposal_id, $entry->round, $entry->level,
                    $entry->action->value, $entry->actor_id, $entry->comment,
                    $entry->created_at->clone()->utc()->format('Y-m-d\TH:i:s\Z'),
                ) !== $entry->hash => 'dữ liệu của dòng (người, hành động, giờ, ghi chú) đã bị thay đổi',
                default => null,
            };

            if ($reason !== null) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => $entry->id, 'reason' => $reason];
            }

            $previous = $entry->hash;
        }

        return ['ok' => true, 'checked' => $checked, 'broken_at' => null, 'reason' => null];
    }

    /** SHA-256 của snapshot ở dạng chuẩn hóa (khóa sắp xếp), nên không đổi khi jsonb sắp lại thứ tự khóa. */
    public static function contentHash(array $snapshot): string
    {
        return hash('sha256', json_encode(self::sortKeys($snapshot), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public static function entryHash(
        ?string $previous,
        string $contentHash,
        int $proposalId,
        int $round,
        ?int $level,
        string $action,
        int $actorId,
        ?string $comment,
        string $createdAt,
    ): string {
        return hash('sha256', implode("\n", [
            $previous ?? '', $contentHash, $proposalId, $round, $level ?? '-', $action, $actorId, $comment ?? '', $createdAt,
        ]));
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(self::sortKeys(...), $value);

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
