<?php

namespace App\Policies;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\User;

class ProposalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Proposal $proposal): bool
    {
        return Proposal::query()->visibleTo($user)->whereKey($proposal->getKey())->exists();
    }

    /** Chỉ thành viên của ít nhất một dự án đang hoạt động mới lập được phiếu. */
    public function create(User $user): bool
    {
        return $user->is_active && $user->projects()->where('projects.is_active', true)->exists();
    }

    /** Chỉ người lập sửa được, và chỉ khi phiếu chưa nằm trong tay người duyệt. */
    public function update(User $user, Proposal $proposal): bool
    {
        return $user->is_active
            && $proposal->requester_id === $user->id
            && $proposal->status->isEditable();
    }

    /** Chỉ xóa nháp của chính mình và chưa từng nộp; phiếu đã nộp thì hủy, không xóa. */
    public function delete(User $user, Proposal $proposal): bool
    {
        return $user->is_active
            && $proposal->requester_id === $user->id
            && $proposal->status === ProposalStatus::Draft
            && $proposal->round === 0;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
