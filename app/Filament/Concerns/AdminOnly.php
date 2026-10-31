<?php

namespace App\Filament\Concerns;

trait AdminOnly
{
    /** Màn hình quản trị: ẩn khỏi menu và chặn cả truy cập trực tiếp bằng đường dẫn với người không phải admin. */
    public static function canAccess(): bool
    {
        return auth()->user()?->is_admin ?? false;
    }
}
