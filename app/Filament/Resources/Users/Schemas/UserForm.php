<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        // Admin không tự tắt quyền hay tự khóa tài khoản của mình (tránh mất quyền quản trị)
        $isSelf = fn (?User $record) => $record?->is(auth()->user()) ?? false;

        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Họ tên')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Email đăng nhập')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('position')
                    ->label('Chức danh')
                    ->placeholder('Ví dụ: Trưởng ban quản lý tòa A')
                    ->maxLength(255),
                TextInput::make('password')
                    ->label('Mật khẩu')
                    ->password()
                    ->revealable()
                    ->rule(Password::default())
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit'
                        ? 'Để trống nếu không đổi mật khẩu.'
                        : 'Tối thiểu 12 ký tự, có chữ hoa, chữ thường và số. Lần đăng nhập đầu, người dùng phải cài ứng dụng xác thực.'),
                Toggle::make('is_admin')
                    ->label('Quản trị viên (quản lý dự án, tài khoản, người duyệt, ngưỡng duyệt)')
                    ->disabled($isSelf),
                Toggle::make('is_active')
                    ->label('Đang hoạt động')
                    ->helperText('Tắt để khóa tài khoản; lịch sử duyệt vẫn được giữ.')
                    ->default(true)
                    ->disabled($isSelf),
            ]);
    }
}
