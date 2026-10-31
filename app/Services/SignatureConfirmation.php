<?php

namespace App\Services;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;

/**
 * "Ký" một lần duyệt = nhập mã 6 số mới từ ứng dụng xác thực của chính người duyệt.
 * Mã đã dùng để đăng nhập (hoặc ký lần trước) bị từ chối, nên phải chờ mã kế tiếp.
 */
final class SignatureConfirmation
{
    public function verifyTotp(User $user, string $code): bool
    {
        $secret = $user->getAppAuthenticationSecret();

        if (blank($secret) || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return AppAuthentication::make()->verifyCode($code, $secret, shouldPreventCodeReuse: true);
    }
}
