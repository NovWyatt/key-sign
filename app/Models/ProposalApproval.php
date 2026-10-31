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
}
