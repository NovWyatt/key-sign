<?php

namespace App\Policies;

use App\Models\ApprovalDelegation;
use App\Models\User;

class ApprovalDelegationPolicy
{
    /** Màn hình ủy quyền dành cho người duyệt, người đang/đã được ủy quyền và quản trị viên. */
    public function viewAny(User $user): bool
    {
        return $user->is_active && (
            $user->is_admin
            || $user->approverAssignments()->exists()
            || ApprovalDelegation::query()->where('delegate_id', $user->id)->exists()
        );
    }

    public function view(User $user, ApprovalDelegation $delegation): bool
    {
        return $user->is_active && ($user->is_admin || in_array($user->id, [$delegation->delegator_id, $delegation->delegate_id], true));
    }

    /** Chỉ người được giao cấp duyệt mới có quyền để ủy quyền; quản trị viên tạo hộ được. */
    public function create(User $user): bool
    {
        return $user->is_active && ($user->is_admin || $user->approverAssignments()->exists());
    }

    /** Ủy quyền không sửa và không xóa: muốn đổi thì thu hồi rồi tạo cái mới, để còn dấu vết. */
    public function update(User $user, ApprovalDelegation $delegation): bool
    {
        return false;
    }

    public function delete(User $user, ApprovalDelegation $delegation): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function revoke(User $user, ApprovalDelegation $delegation): bool
    {
        return $user->is_active
            && in_array($delegation->state(), ['active', 'upcoming'], true)
            && ($user->is_admin || in_array($user->id, [$delegation->delegator_id, $delegation->delegate_id], true));
    }
}
