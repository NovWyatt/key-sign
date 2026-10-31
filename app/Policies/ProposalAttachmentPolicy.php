<?php

namespace App\Policies;

use App\Models\ProposalAttachment;
use App\Models\User;

class ProposalAttachmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    /** Ai xem được phiếu thì xem/tải được file của phiếu đó. */
    public function view(User $user, ProposalAttachment $attachment): bool
    {
        return $user->can('view', $attachment->proposal);
    }

    /** Có tạo được hay không còn tùy phiếu cụ thể: màn hình kiểm tra thêm quyền sửa phiếu. */
    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function delete(User $user, ProposalAttachment $attachment): bool
    {
        return $user->can('update', $attachment->proposal);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active;
    }
}
