<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ApprovalAction: string implements HasColor, HasLabel
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Submitted => 'Nộp phiếu',
            self::Approved => 'Duyệt',
            self::Rejected => 'Từ chối',
            self::Returned => 'Trả về sửa',
            self::Cancelled => 'Hủy phiếu',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Submitted => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Returned => 'warning',
            self::Cancelled => 'gray',
        };
    }

    /** Hành động của người duyệt tại một cấp (khác với nộp và hủy của người lập). */
    public function isDecision(): bool
    {
        return in_array($this, [self::Approved, self::Rejected, self::Returned], true);
    }
}
