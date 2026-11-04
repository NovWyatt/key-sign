<?php

namespace App\Services;

use App\Exceptions\DelegationException;
use App\Models\ApprovalDelegation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tạo và thu hồi ủy quyền duyệt. Người được ủy quyền ký thay ở mọi cấp, mọi dự án mà người
 * ủy quyền đang được giao, bằng mã xác thực của chính mình; nhật ký ghi "thay mặt".
 */
final class ApprovalDelegations
{
    /** Vắng lâu hơn thì nên đổi người duyệt trong màn hình quản trị, không ủy quyền mãi. */
    public const MAX_DAYS = 90;

    public function __construct(private readonly ProposalNotifier $notifier) {}

    public function grant(
        User $by,
        User $delegator,
        User $delegate,
        CarbonInterface|string $from,
        CarbonInterface|string $to,
        ?string $reason = null,
    ): ApprovalDelegation {
        $from = Carbon::parse($from)->toDateString();
        $to = Carbon::parse($to)->toDateString();

        $delegation = DB::transaction(function () use ($by, $delegator, $delegate, $from, $to, $reason) {
            // Khóa dòng của cả hai người (theo thứ tự id để không kẹt chéo): hai yêu cầu cùng lúc
            // không thể cùng qua bước kiểm tra trùng khoảng ngày bên dưới.
            User::query()->whereKey([$delegator->id, $delegate->id])->orderBy('id')->lockForUpdate()->get();
            $delegator->refresh();
            $delegate->refresh();

            if (! $by->is_admin && $by->id !== $delegator->id) {
                throw new DelegationException('Chỉ quản trị viên mới tạo được ủy quyền thay cho người khác.');
            }
            if ($delegator->id === $delegate->id) {
                throw new DelegationException('Không thể ủy quyền cho chính mình.');
            }
            if (! $delegator->is_active || ! $delegate->is_active) {
                throw new DelegationException('Tài khoản của người ủy quyền hoặc người được ủy quyền đang bị khóa.');
            }
            if (! $delegator->approverAssignments()->exists()) {
                throw new DelegationException("{$delegator->name} chưa được giao cấp duyệt nào nên không có gì để ủy quyền.");
            }
            if ($from < ApprovalDelegation::today()) {
                throw new DelegationException('Ngày bắt đầu không được ở trong quá khứ.');
            }
            if ($to < $from) {
                throw new DelegationException('Ngày kết thúc phải từ ngày bắt đầu trở đi.');
            }
            if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1 > self::MAX_DAYS) {
                throw new DelegationException('Mỗi lần ủy quyền tối đa '.self::MAX_DAYS.' ngày. Vắng lâu hơn thì nhờ quản trị viên đổi người duyệt.');
            }
            if (ApprovalDelegation::query()->where('delegator_id', $delegator->id)->overlapping($from, $to)->exists()) {
                throw new DelegationException("{$delegator->name} đã có một ủy quyền khác trùng khoảng ngày này. Thu hồi ủy quyền đó trước nếu muốn đổi người.");
            }
            if (ApprovalDelegation::query()->where('delegator_id', $delegate->id)->overlapping($from, $to)->exists()) {
                throw new DelegationException("{$delegate->name} cũng đang ủy quyền vắng trong khoảng ngày này nên không ký thay được.");
            }

            return ApprovalDelegation::create([
                'delegator_id' => $delegator->id,
                'delegate_id' => $delegate->id,
                'starts_on' => $from,
                'ends_on' => $to,
                'reason' => filled($reason) ? trim($reason) : null,
                'created_by' => $by->id,
            ]);
        });

        rescue(fn () => $this->notifier->delegationGranted($delegation), report: true);

        return $delegation;
    }

    /** Dừng ủy quyền trước hạn. Người ủy quyền, người được ủy quyền (từ chối nhận) và quản trị viên đều làm được. */
    public function revoke(ApprovalDelegation $delegation, User $by): ApprovalDelegation
    {
        $delegation = DB::transaction(function () use ($delegation, $by) {
            $d = ApprovalDelegation::query()->lockForUpdate()->findOrFail($delegation->getKey());

            if (! $by->is_admin && ! in_array($by->id, [$d->delegator_id, $d->delegate_id], true)) {
                throw new DelegationException('Bạn không có quyền thu hồi ủy quyền này.');
            }
            if ($d->state() === 'revoked') {
                throw new DelegationException('Ủy quyền này đã được thu hồi rồi.');
            }
            if ($d->state() === 'ended') {
                throw new DelegationException('Ủy quyền này đã hết hạn, không cần thu hồi.');
            }

            $d->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id])->save();

            return $d;
        });

        rescue(fn () => $this->notifier->delegationRevoked($delegation, $by), report: true);

        return $delegation;
    }
}
