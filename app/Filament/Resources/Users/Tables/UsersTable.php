<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('position')->label('Chức danh')->placeholder('-'),
                IconColumn::make('is_admin')->label('Quản trị')->boolean(),
                IconColumn::make('is_active')->label('Hoạt động')->boolean(),
                IconColumn::make('has_mfa')
                    ->label('Đã cài 2FA')
                    ->state(fn (User $record) => filled($record->app_authentication_secret))
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_active')->label('Hoạt động'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resetMfa')
                    ->label('Đặt lại 2FA')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Dùng khi người này mất điện thoại. Lần đăng nhập tới họ phải cài lại ứng dụng xác thực.')
                    ->visible(fn (User $record) => filled($record->app_authentication_secret))
                    ->action(function (User $record) {
                        $record->saveAppAuthenticationSecret(null);
                        $record->saveAppAuthenticationRecoveryCodes(null);

                        Notification::make()->success()->title("Đã đặt lại 2FA cho {$record->name}")->send();
                    }),
            ]);
    }
}
