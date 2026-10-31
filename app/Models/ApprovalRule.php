<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

#[Fillable(['limit_amount', 'levels'])]
class ApprovalRule extends Model
{
    protected function casts(): array
    {
        return [
            'limit_amount' => 'integer',
            'levels' => 'integer',
        ];
    }

    /** Số cấp duyệt cần cho một khoản đề xuất, theo bảng ngưỡng đang cấu hình. */
    public static function requiredLevels(int $amount): int
    {
        return static::levelsFor(
            $amount,
            static::query()->orderByRaw('limit_amount asc nulls last')->get(),
        );
    }

    /**
     * Chọn bậc duyệt cho $amount (đồng). Hàm thuần, không đụng database, để test được.
     *
     * @param  Collection<int, ApprovalRule>  $rules  xếp theo limit_amount tăng dần; bậc không giới hạn
     *                                                (limit_amount = null) nằm cuối
     */
    public static function levelsFor(int $amount, Collection $rules): int
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Số tiền đề xuất phải lớn hơn 0.');
        }

        // Mốc trên thuộc về bậc thấp hơn: đúng 3.000.000 chỉ cần 1 cấp, 3.000.001 cần 2 cấp.
        // Tự sắp lại để không phụ thuộc thứ tự truyền vào; bậc không giới hạn (null) xếp cuối.
        $rule = $rules
            ->sortBy(fn (ApprovalRule $rule) => $rule->limit_amount ?? PHP_INT_MAX)
            ->first(fn (ApprovalRule $rule) => $rule->limit_amount === null || $amount <= $rule->limit_amount);

        return $rule?->levels
            ?? throw new LogicException('Bảng ngưỡng duyệt thiếu bậc cuối (không giới hạn số tiền).');
    }
}
