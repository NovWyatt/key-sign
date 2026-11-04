<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

// revoked_at/revoked_by không nằm trong $fillable: chỉ App\Services\ApprovalDelegations::revoke đặt chúng.
#[Fillable(['delegator_id', 'delegate_id', 'starts_on', 'ends_on', 'reason', 'created_by'])]
class ApprovalDelegation extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'revoked_at' => 'datetime',
        ];
    }

    /** Người vắng, giao quyền ký của mình. */
    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    /** Người ký thay. */
    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /** Ngày hôm nay theo giờ Việt Nam: khoảng ủy quyền tính theo lịch ở đây, app thì chạy UTC. */
    public static function today(): string
    {
        return now('Asia/Ho_Chi_Minh')->toDateString();
    }

    /** Ủy quyền có hiệu lực vào ngày $on (mặc định hôm nay). */
    public function scopeActive(Builder $query, ?string $on = null): Builder
    {
        $on ??= self::today();

        return $query->whereNull('revoked_at')->where('starts_on', '<=', $on)->where('ends_on', '>=', $on);
    }

    /** Ủy quyền chưa thu hồi có ít nhất một ngày chung với [$from, $to]. */
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query->whereNull('revoked_at')->where('starts_on', '<=', $to)->where('ends_on', '>=', $from);
    }

    /**
     * Truy vấn con: id những người đang ủy quyền cho $user hôm nay (và còn hoạt động).
     * Chỉ một bước: quyền $user nhận được không chuyển tiếp được cho người thứ ba.
     */
    public static function delegatorIdsFor(User $user): QueryBuilder
    {
        return static::query()
            ->active()
            ->where('delegate_id', $user->id)
            ->whereHas('delegator', fn (Builder $q) => $q->where('is_active', true))
            ->select('delegator_id')
            ->toBase();
    }

    /**
     * Người đang ký thay cho từng người trong $userIds hôm nay, theo id người ủy quyền.
     *
     * @param  iterable<int>  $userIds
     * @return Collection<int, User>
     */
    public static function activeDelegatesOf(iterable $userIds): Collection
    {
        return static::query()
            ->active()
            ->whereIn('delegator_id', collect($userIds)->all())
            ->whereHas('delegate', fn (Builder $q) => $q->where('is_active', true))
            ->with('delegate')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (ApprovalDelegation $d) => [$d->delegator_id => $d->delegate]);
    }

    /** @return 'revoked'|'ended'|'upcoming'|'active' */
    public function state(): string
    {
        $today = self::today();

        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->ends_on->toDateString() < $today => 'ended',
            $this->starts_on->toDateString() > $today => 'upcoming',
            default => 'active',
        };
    }

    public function stateLabel(): string
    {
        return match ($this->state()) {
            'revoked' => 'Đã thu hồi',
            'ended' => 'Đã hết hạn',
            'upcoming' => 'Sắp tới',
            'active' => 'Đang hiệu lực',
        };
    }

    public function stateColor(): string
    {
        return match ($this->state()) {
            'active' => 'success',
            'upcoming' => 'info',
            default => 'gray',
        };
    }
}
