<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'address', 'is_active'])]
class Project extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Người được lập đề xuất cho dự án. */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /** Người duyệt riêng của dự án; cấp nào không có thì dùng người duyệt chung (project_id NULL). */
    public function approvers(): HasMany
    {
        return $this->hasMany(Approver::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    /**
     * Người đang hoạt động được duyệt ở $level. Dự án đã có người duyệt riêng ở cấp đó thì chỉ
     * dùng họ; chưa có thì dùng danh sách chung toàn công ty.
     *
     * @return Collection<int, User>
     */
    public function approverUsers(int $level): Collection
    {
        $ids = $this->approvers()->where('level', $level)->pluck('user_id');

        if ($ids->isEmpty()) {
            $ids = Approver::query()->whereNull('project_id')->where('level', $level)->pluck('user_id');
        }

        return User::query()->whereIn('id', $ids)->where('is_active', true)->get();
    }

    /**
     * Các cấp trong 1..$levels chưa có ai duyệt được; phiếu cần các cấp này sẽ kẹt nếu cứ nộp.
     *
     * @return list<int>
     */
    public function levelsWithoutApprover(int $levels): array
    {
        return collect(range(1, $levels))
            ->reject(fn (int $level) => $this->approverUsers($level)->isNotEmpty())
            ->values()
            ->all();
    }
}
