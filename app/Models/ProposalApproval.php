<?php

namespace App\Models;

use App\Enums\ApprovalAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nhật ký chỉ ghi thêm: trigger trong database chặn UPDATE, DELETE và TRUNCATE.
#[Fillable([
    'proposal_id', 'round', 'level', 'action', 'actor_id', 'comment',
    'snapshot', 'content_hash', 'prev_hash', 'hash', 'ip', 'user_agent',
])]
class ProposalApproval extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
            'snapshot' => 'array',
            'round' => 'integer',
            'level' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Người được ký thay (theo snapshot lúc ký), null nếu người thực hiện tự ký bằng quyền của mình.
     *
     * @return ?array{id: int, name: string, email: string, position: ?string}
     */
    public function onBehalfOf(): ?array
    {
        return $this->snapshot['on_behalf_of'] ?? null;
    }

    /** "Tên" hoặc "Tên (thay mặt Người vắng)", đúng như lúc ký dù sau này tài khoản có đổi tên. */
    public function signerLabel(): string
    {
        $name = $this->snapshot['actor']['name'];
        $principal = $this->onBehalfOf();

        return $principal === null ? $name : "{$name} (thay mặt {$principal['name']})";
    }
}
