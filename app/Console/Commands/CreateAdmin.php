<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {--name= : Họ tên} {--email= : Email đăng nhập}';

    protected $description = 'Tạo tài khoản quản trị viên (dùng khi mới triển khai hoặc mất hết admin)';

    public function handle(): int
    {
        $name = $this->option('name') ?: text('Họ tên', required: true);
        $email = $this->option('email') ?: text(
            'Email đăng nhập',
            required: true,
            validate: fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Email không hợp lệ.',
        );

        if (User::query()->where('email', $email)->exists()) {
            $this->error("Đã có tài khoản {$email}. Sửa quyền trong màn hình Tài khoản thay vì tạo mới.");

            return self::FAILURE;
        }

        // Mật khẩu chỉ nhập qua dấu nhắc ẩn, không nhận qua tham số dòng lệnh (sẽ lộ trong lịch sử shell)
        $secret = password(
            'Mật khẩu (tối thiểu 12 ký tự, có chữ hoa, chữ thường và số)',
            required: true,
            validate: fn (string $value) => Validator::make(['password' => $value], ['password' => Password::default()])->errors()->first('password') ?: null,
        );
        password('Nhập lại mật khẩu', required: true, validate: fn (string $value) => $value === $secret ? null : 'Hai lần nhập không khớp.');

        (new User)->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $secret,
            'is_admin' => true,
            'is_active' => true,
        ])->save();

        $this->info("Đã tạo quản trị viên {$email}.");
        $this->line('Lần đăng nhập đầu tiên sẽ phải cài ứng dụng xác thực (Google Authenticator, Microsoft Authenticator...).');

        return self::SUCCESS;
    }
}
